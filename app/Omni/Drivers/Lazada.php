<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

/** Lazada IM, diambil berkala. Format mengikuti dokumen komunitas, belum diuji ke server asli. */
class Lazada extends Driver
{
    public static function sign(string $path, array $params, string $secret): string
    {
        unset($params['sign']);
        ksort($params);
        $s = $path;
        foreach ($params as $k => $v) {
            $s .= $k.$v;
        }

        return strtoupper(hash_hmac('sha256', $s, $secret));
    }

    private function call(string $method, string $path, array $params = []): array
    {
        $this->need('app_key', 'app_secret', 'access_token');
        $params += ['app_key' => $this->channel->cred('app_key'), 'timestamp' => (string) now()->getTimestampMs(), 'access_token' => $this->channel->cred('access_token'), 'sign_method' => 'sha256'];
        $params['sign'] = self::sign($path, $params, $this->channel->cred('app_secret'));
        $r = $method === 'GET' ? Http::timeout(25)->get('https://api.lazada.co.id/rest'.$path, $params) : Http::timeout(25)->asForm()->post('https://api.lazada.co.id/rest'.$path, $params);
        if ((string) $r->json('code', '-1') !== '0') {
            throw new ChannelException('Lazada: '.($r->json('message') ?? 'gagal'), $r->serverError());
        }

        return $r->json('data') ?? [];
    }

    public function test(): string
    {
        $this->call('GET', '/im/session/list', ['start_time' => (string) now()->getTimestampMs(), 'page_size' => '1']);

        return 'Terhubung ke Lazada Chat';
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $a = $m->attachments[0] ?? null;
        $p = ['session_id' => $c->external_id] + ($a && ($a['type'] ?? '') === 'image'
            ? ['template_id' => '3', 'img_url' => $this->publicUrl($a), 'width' => '800', 'height' => '800'] : ['template_id' => '1', 'txt' => $this->textWithOptions($m)]);
        $d = $this->call('POST', '/im/message/send', $p);

        return $d['message_id'] ?? null;
    }

    public function poll(): iterable
    {
        $since = (int) ($this->channel->state['last_ms'] ?? now()->subDay()->getTimestampMs());
        $max = $since;
        $d = $this->call('GET', '/im/session/list', ['start_time' => (string) now()->getTimestampMs(), 'page_size' => '20']);
        foreach ($d['session_list'] ?? [] as $s) {
            if ((int) ($s['last_message_time'] ?? 0) <= $since) {
                continue;
            }
            $list = $this->call('GET', '/im/message/list', ['session_id' => $s['session_id'], 'start_time' => (string) now()->getTimestampMs(), 'page_size' => '20']);
            foreach (array_reverse($list['message_list'] ?? []) as $m) {
                $t = (int) ($m['send_time'] ?? 0);
                $max = max($max, $t);
                if ($t <= $since || (int) ($m['from_account_type'] ?? 1) !== 1) {
                    continue;
                }
                $c = json_decode($m['content'] ?? '{}', true) ?: [];
                yield new InboundMessage(userId: (string) ($s['buyer_id'] ?? $s['session_id']), externalId: (string) $m['message_id'], type: isset($c['imgUrl']) ? 'image' : 'text', text: $c['txt'] ?? null,
                    attachments: isset($c['imgUrl']) ? [['type' => 'image', 'url' => $c['imgUrl']]] : [], name: $s['title'] ?? null, at: Carbon::createFromTimestampMs($t), threadId: (string) $s['session_id']);
            }
        }
        $this->channel->putState(['last_ms' => $max]);
    }
}
