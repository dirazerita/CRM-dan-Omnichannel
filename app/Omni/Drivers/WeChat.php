<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

/** Akun resmi WeChat (Service Account). Mode pesan tanpa enkripsi. */
class WeChat extends Driver
{
    private const API = 'https://api.weixin.qq.com/cgi-bin';

    private function token(bool $fresh = false): string
    {
        $this->need('app_id', 'app_secret');
        $key = 'wechat:'.$this->channel->id;
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, 6600, function () {
            $r = Http::timeout(20)->get(self::API.'/token', ['grant_type' => 'client_credential', 'appid' => $this->channel->cred('app_id'), 'secret' => $this->channel->cred('app_secret')]);

            return $r->json('access_token') ?? throw new ChannelException('WeChat: '.($r->json('errmsg') ?? 'token ditolak'), $r->serverError(), true);
        });
    }

    private function call(string $path, array $body): array
    {
        foreach ([false, true] as $again) {
            // WeChat meminta huruf Unicode apa adanya, bukan bentuk \uXXXX.
            $r = Http::timeout(25)->withBody(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'application/json')->post(self::API.$path.'?access_token='.$this->token($again));
            $code = (int) $r->json('errcode');
            if (! in_array($code, [40001, 40014, 42001], true)) {
                break;
            }
        }
        if ($code) {
            throw new ChannelException($code === 45015 ? 'Sudah lewat 48 jam sejak pesan terakhir pelanggan di WeChat.' : ($code === 45047 ? 'Batas lima balasan WeChat habis. Tunggu pelanggan menulis lagi.' : 'WeChat: '.$r->json('errmsg')), $code === -1);
        }

        return $r->json() ?? [];
    }

    public function test(): string
    {
        $this->token(true);

        return 'Kunci WeChat berlaku';
    }

    private function signed(Request $r): bool
    {
        $t = $this->channel->cred('token');
        $a = [$t, (string) $r->query('timestamp'), (string) $r->query('nonce')];
        sort($a, SORT_STRING);

        return $t && hash_equals(sha1(implode('', $a)), (string) $r->query('signature'));
    }

    public function challenge(Request $request): ?Response
    {
        return $this->signed($request) ? response((string) $request->query('echostr'))->header('Content-Type', 'text/plain') : null;
    }

    public function verify(Request $request): bool
    {
        // Tanda tangan WeChat tidak mencakup isi pesan, jadi yang sudah lama ditolak.
        return $this->signed($request) && abs(time() - (int) $request->query('timestamp')) < 600;
    }

    public function webhookResponse(): Response
    {
        return response('success');
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $to = (string) $c->identity?->external_id;
        if ($a = $m->attachments[0] ?? null) {
            $path = $this->localPath($a);
            if (($a['type'] ?? '') !== 'image' || ! $path) {
                throw new ChannelException('WeChat di sini hanya menerima teks dan gambar.');
            }
            $r = Http::timeout(60)->attach('media', file_get_contents($path), basename($path))->post(self::API.'/media/upload?type=image&access_token='.$this->token());
            $this->call('/message/custom/send', ['touser' => $to, 'msgtype' => 'image', 'image' => ['media_id' => $r->json('media_id') ?? throw new ChannelException('WeChat menolak gambar: '.$r->json('errmsg'))]]);
            if (blank($m->body)) {
                return null;
            }
        }
        $this->call('/message/custom/send', ['touser' => $to, 'msgtype' => 'text', 'text' => ['content' => $this->textWithOptions($m)]]);

        return null;
    }

    public function download(array $a): ?array
    {
        if (empty($a['media_id'])) {
            return parent::download($a);
        }
        $r = Http::timeout(60)->get(self::API.'/media/get', ['access_token' => $this->token(), 'media_id' => $a['media_id']]);

        return $r->successful() && ! $r->json('errcode') ? [$r->body(), $r->header('Content-Type') ?: null] : null;
    }

    public function parse(array $p): iterable
    {
        $type = $p['MsgType'] ?? '';
        if ($type === 'event' || empty($p['FromUserName'])) {
            return;
        }
        $file = ['image' => 'image', 'voice' => 'audio', 'video' => 'video', 'shortvideo' => 'video'][$type] ?? null;
        yield new InboundMessage(userId: (string) $p['FromUserName'], externalId: (string) ($p['MsgId'] ?? ''), type: $file ?? ($type === 'location' ? 'location' : 'text'),
            text: match ($type) {
                'text' => (string) ($p['Content'] ?? ''), 'link' => trim(($p['Title'] ?? '').' '.($p['Url'] ?? '')), 'location' => (string) ($p['Label'] ?? ''), default => null,
            }, attachments: $file ? [array_filter(['type' => $file, 'media_id' => $p['MediaId'] ?? null, 'url' => $p['PicUrl'] ?? null, 'voice' => $type === 'voice'])] : [],
            payload: $type === 'location' ? ['location' => ['lat' => $p['Location_X'] ?? null, 'lng' => $p['Location_Y'] ?? null, 'name' => $p['Label'] ?? null]] : [],
            at: isset($p['CreateTime']) ? Carbon::createFromTimestamp((int) $p['CreateTime']) : null);
    }

    /** WeChat mengirim XML. Entitas luar tidak pernah dimuat. */
    public function payload(Request $request): array
    {
        $x = @simplexml_load_string($request->getContent(), options: LIBXML_NOCDATA | LIBXML_NONET);

        return $x ? array_filter(json_decode(json_encode($x), true) ?: [], 'is_scalar') : [];
    }
}
