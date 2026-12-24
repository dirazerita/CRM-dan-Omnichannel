<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use App\Omni\InboundStatus;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * TikTok Business Messaging API (DM).
 * Dokumen resmi tidak dapat dibaca saat penulisan; bentuk data mengikuti integrasi sumber terbuka. Belum diuji ke server asli.
 */
class TikTok extends Driver
{
    private const BASE = 'https://business-api.tiktok.com/open_api/v1.3';

    private function call(string $method, string $path, array $data): array
    {
        $this->need('access_token', 'business_id');
        $r = Http::timeout(25)->withHeaders(['Access-Token' => $this->channel->cred('access_token')])->{$method}(self::BASE.$path, $data);
        if ((int) $r->json('code', -1) !== 0) {
            throw new ChannelException('TikTok: '.($r->json('message') ?? 'gagal'), $r->serverError(), in_array((int) $r->json('code'), [40104, 40105], true));
        }

        return $r->json('data') ?? [];
    }

    public function test(): string
    {
        $this->need('client_id', 'app_secret');
        $this->call('post', '/business/webhook/update/', ['app_id' => $this->channel->cred('client_id'), 'secret' => $this->channel->cred('app_secret'), 'event_type' => 'DIRECT_MESSAGE', 'callback_url' => $this->channel->webhookUrl()]);

        return 'Webhook TikTok terpasang';
    }

    public function verify(Request $request): bool
    {
        parse_str(str_replace(',', '&', (string) $request->header('Tiktok-Signature')), $sig);
        $secret = $this->channel->cred('app_secret');

        return $secret && isset($sig['t'], $sig['s']) && abs(time() - (int) $sig['t']) < 600
            && hash_equals(hash_hmac('sha256', $sig['t'].'.'.$request->getContent(), $secret), $sig['s']);
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $d = $this->call('post', '/business/message/send/', $this->body($m, $c));

        return $d['message']['message_id'] ?? $d['message_id'] ?? null;
    }

    public function body(Message $m, Conversation $c): array
    {
        $b = ['business_id' => $this->channel->cred('business_id'), 'recipient_type' => 'CONVERSATION', 'recipient' => $c->external_id];
        if ($a = $m->attachments[0] ?? null) {
            if (($a['type'] ?? '') !== 'image' || ! ($path = $this->localPath($a))) {
                throw new ChannelException('TikTok hanya menerima gambar JPG atau PNG.');
            }
            $r = Http::timeout(40)->withHeaders(['Access-Token' => $this->channel->cred('access_token')])->attach('file', file_get_contents($path), $a['name'] ?? 'gambar.jpg')
                ->post(self::BASE.'/business/message/media/upload/', ['business_id' => $this->channel->cred('business_id'), 'media_type' => 'IMAGE']);
            if (! $r->json('data.media_id')) {
                throw new ChannelException('TikTok menolak gambar: '.$r->json('message'));
            }

            return $b + ['message_type' => 'IMAGE', 'image' => ['media_id' => $r->json('data.media_id')]];
        }

        return $b + ['message_type' => 'TEXT', 'text' => ['body' => $this->textWithOptions($m)]];
    }

    public function download(array $a): ?array
    {
        $d = $this->call('post', '/business/message/media/download/', ['business_id' => $this->channel->cred('business_id'), 'conversation_id' => $a['conversation_id'] ?? '', 'message_id' => $a['message_id'] ?? '', 'media_id' => $a['media_id'] ?? '', 'media_type' => 'IMAGE']);
        $url = $d['download_url'] ?? null;
        $r = $url ? Http::timeout(40)->withHeaders(['x-user' => $this->channel->cred('access_token')])->get($url) : null;

        return $r?->ok() ? [$r->body(), $r->header('Content-Type')] : null;
    }

    public function parse(array $p): iterable
    {
        $c = is_string($p['content'] ?? null) ? (json_decode($p['content'], true) ?: []) : ($p['content'] ?? []);
        $event = $p['event'] ?? '';
        if ($event === 'im_mark_read_msg') {
            yield new InboundStatus('read', userId: $c['from_user']['id'] ?? '', watermarkMs: (int) ($c['read']['last_read_timestamp'] ?? 0));

            return;
        }
        if (! in_array($event, ['im_receive_msg', 'im_send_msg'], true)) {
            return;
        }
        $echo = $event === 'im_send_msg';
        $user = ($echo ? $c['to_user']['id'] ?? $c['to'] ?? null : $c['from_user']['id'] ?? $c['from'] ?? null) ?? $c['conversation_id'];
        $type = $c['type'] ?? 'text';
        yield new InboundMessage(userId: (string) $user, externalId: $c['message_id'] ?? null, type: $type === 'image' ? 'image' : 'text',
            text: $c['text']['body'] ?? ($type === 'share_post' ? 'Membagikan video: '.($c['share_post']['embed_url'] ?? '') : null),
            attachments: $type === 'image' ? [['type' => 'image', 'media_id' => $c['image']['media_id'] ?? null, 'conversation_id' => $c['conversation_id'], 'message_id' => $c['message_id']]] : [],
            name: $c['from_user']['display_name'] ?? null, at: isset($c['timestamp']) ? Carbon::createFromTimestampMs((int) $c['timestamp']) : null,
            threadId: $c['conversation_id'] ?? null, isEcho: $echo);
    }

    public function refreshToken(): void
    {
        if (! $this->channel->cred('refresh_token')) {
            return;
        }
        $r = Http::timeout(20)->post(self::BASE.'/tt_user/oauth2/refresh_token/', ['client_id' => $this->channel->cred('client_id'), 'client_secret' => $this->channel->cred('app_secret'), 'grant_type' => 'refresh_token', 'refresh_token' => $this->channel->cred('refresh_token')]);
        if ($t = $r->json('data.access_token')) {
            $this->channel->update(['credentials' => array_merge($this->channel->credentials, ['access_token' => $t, 'refresh_token' => $r->json('data.refresh_token') ?: $this->channel->cred('refresh_token')])]);
            $this->channel->putState(['token_refreshed_at' => now()->toIso8601String()]);
        }
    }
}
