<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** Layanan pelanggan TikTok Shop dan Tokopedia. Format mengikuti SDK komunitas, belum diuji ke server asli. */
class TikTokShop extends Driver
{
    public static function sign(string $path, array $query, string $body, string $secret): string
    {
        unset($query['sign'], $query['access_token']);
        ksort($query);
        $s = $path;
        foreach ($query as $k => $v) {
            $s .= $k.$v;
        }

        return hash_hmac('sha256', $secret.$s.$body.$secret, $secret);
    }

    private function call(string $method, string $path, array $body = [], array $query = []): array
    {
        $this->need('app_key', 'app_secret', 'access_token', 'shop_cipher');
        $path = '/customer_service/202309'.$path;
        $query += ['app_key' => $this->channel->cred('app_key'), 'timestamp' => time(), 'shop_cipher' => $this->channel->cred('shop_cipher')];
        $json = $method === 'GET' ? '' : json_encode($body ?: new \stdClass);
        $query['sign'] = self::sign($path, $query, $json, $this->channel->cred('app_secret'));
        $req = Http::timeout(25)->withHeaders(['x-tts-access-token' => $this->channel->cred('access_token')]);
        $url = 'https://open-api.tiktokglobalshop.com'.$path.'?'.http_build_query($query);
        $r = $method === 'GET' ? $req->get($url) : $req->withBody($json, 'application/json')->post($url);
        if ((int) $r->json('code', -1) !== 0) {
            throw new ChannelException('TikTok Shop: '.($r->json('message') ?? 'gagal'), $r->serverError(), $r->status() === 401);
        }

        return $r->json('data') ?? [];
    }

    public function test(): string
    {
        $this->call('GET', '/conversations', [], ['page_size' => 1]);

        return 'Terhubung ke TikTok Shop';
    }

    public function verify(Request $request): bool
    {
        $s = $this->channel->cred('app_secret');

        return $s && hash_equals(hash_hmac('sha256', $this->channel->cred('app_key').$request->getContent(), $s), (string) $request->header('Authorization'));
    }

    public function send(Message $m, Conversation $c): ?string
    {
        if ($m->attachments) {
            throw new ChannelException('Lampiran belum didukung di TikTok Shop. Kirim teks atau tautan.');
        }
        $d = $this->call('POST', '/conversations/'.$c->external_id.'/messages', ['type' => 'TEXT', 'content' => json_encode(['content' => $this->textWithOptions($m)])]);

        return $d['message_id'] ?? null;
    }

    public function parse(array $p): iterable
    {
        if ((int) ($p['type'] ?? 0) !== 14) {
            return;
        }
        $d = $p['data'] ?? [];
        $role = strtoupper($d['sender']['role'] ?? 'BUYER');
        if ($role !== 'BUYER') {
            return;
        }
        $content = json_decode($d['content'] ?? '{}', true) ?: [];
        $type = strtoupper($d['type'] ?? 'TEXT');
        yield new InboundMessage(userId: (string) ($d['sender']['im_user_id'] ?? $d['conversation_id']), externalId: (string) ($d['message_id'] ?? $p['tts_notification_id'] ?? ''), type: $type === 'IMAGE' ? 'image' : 'text',
            text: $content['content'] ?? match ($type) {
                'PRODUCT_CARD' => 'Produk '.($content['product_id'] ?? ''), 'ORDER_CARD' => 'Pesanan '.($content['order_id'] ?? ''), default => null,
            }, attachments: $type === 'IMAGE' && isset($content['url']) ? [['type' => 'image', 'url' => $content['url']]] : [], name: $d['sender']['nickname'] ?? null,
            at: isset($d['create_time']) ? Carbon::createFromTimestamp((int) $d['create_time']) : null, threadId: (string) ($d['conversation_id'] ?? ''));
    }
}
