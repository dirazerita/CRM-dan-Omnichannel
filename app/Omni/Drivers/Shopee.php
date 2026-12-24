<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** Shopee SellerChat (aplikasi Seller In House). Format mengikuti laporan pihak ketiga, belum diuji ke server asli. */
class Shopee extends Driver
{
    private const HOST = 'https://partner.shopeemobile.com';

    public static function sign(string $partnerId, string $path, int $ts, string $key, string $token = '', string $shop = ''): string
    {
        return hash_hmac('sha256', $partnerId.$path.$ts.$token.$shop, $key);
    }

    private function call(string $method, string $path, array $data = []): array
    {
        $this->need('partner_id', 'partner_key', 'shop_id', 'access_token');
        $path = '/api/v2/'.$path;
        $ts = time();
        $c = $this->channel;
        $q = ['partner_id' => (int) $c->cred('partner_id'), 'timestamp' => $ts, 'access_token' => $c->cred('access_token'), 'shop_id' => (int) $c->cred('shop_id'),
            'sign' => self::sign($c->cred('partner_id'), $path, $ts, $c->cred('partner_key'), $c->cred('access_token'), $c->cred('shop_id'))];
        $r = $method === 'GET' ? Http::timeout(25)->get(self::HOST.$path, $q + $data) : Http::timeout(25)->post(self::HOST.$path.'?'.http_build_query($q), $data);
        if ($r->failed() || $r->json('error')) {
            throw new ChannelException('Shopee: '.($r->json('message') ?: $r->json('error') ?: 'gagal'), $r->serverError(), str_contains((string) $r->json('error'), 'auth'));
        }

        return $r->json('response') ?? [];
    }

    public function test(): string
    {
        $this->call('GET', 'sellerchat/get_conversation_list', ['direction' => 'latest', 'type' => 'all', 'page_size' => 1]);

        return 'Terhubung ke Shopee Chat';
    }

    public function verify(Request $request): bool
    {
        $k = $this->channel->cred('partner_key');

        return $k && hash_equals(hash_hmac('sha256', $this->channel->webhookUrl().'|'.$request->getContent(), $k), (string) $request->header('Authorization'));
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $a = $m->attachments[0] ?? null;
        $image = $a && ($a['type'] ?? '') === 'image';
        if ($a && ! $image) {
            throw new ChannelException('Shopee Chat hanya menerima teks dan gambar.');
        }
        $d = $this->call('POST', 'sellerchat/send_message', ['to_id' => (int) $c->identity?->external_id, 'message_type' => $image ? 'image' : 'text',
            'content' => $image ? ['image_url' => $this->publicUrl($a)] : ['text' => $this->textWithOptions($m)]]);

        return isset($d['message_id']) ? (string) $d['message_id'] : null;
    }

    public function parse(array $p): iterable
    {
        if ((int) ($p['code'] ?? 0) !== 10 || ($p['data']['type'] ?? '') !== 'message') {
            return;
        }
        $c = $p['data']['content'] ?? [];
        if ((string) ($c['from_shop_id'] ?? '') === (string) $this->channel->cred('shop_id')) {
            return;
        }
        $body = $c['content'] ?? [];
        $t = $c['message_type'] ?? 'text';
        yield new InboundMessage(userId: (string) ($c['from_id'] ?? ''), externalId: (string) ($c['message_id'] ?? ''), type: $t === 'image' ? 'image' : 'text',
            text: $body['text'] ?? ($t === 'item' ? 'Produk '.($body['item_id'] ?? '') : ($t === 'order' ? 'Pesanan '.($body['order_sn'] ?? '') : null)),
            attachments: $t === 'image' && isset($body['url']) ? [['type' => 'image', 'url' => $body['url']]] : [], name: $c['from_user_name'] ?? null,
            at: isset($c['created_timestamp']) ? Carbon::createFromTimestamp((int) $c['created_timestamp']) : null, threadId: (string) ($c['conversation_id'] ?? ''));
    }

    public function refreshToken(): void
    {
        $c = $this->channel;
        if (! $c->cred('refresh_token')) {
            return;
        }
        $path = '/api/v2/auth/access_token/get';
        $ts = time();
        $r = Http::timeout(20)->post(self::HOST.$path.'?'.http_build_query(['partner_id' => (int) $c->cred('partner_id'), 'timestamp' => $ts, 'sign' => self::sign($c->cred('partner_id'), $path, $ts, $c->cred('partner_key'))]),
            ['refresh_token' => $c->cred('refresh_token'), 'partner_id' => (int) $c->cred('partner_id'), 'shop_id' => (int) $c->cred('shop_id')]);
        if ($t = $r->json('access_token')) {
            $c->update(['credentials' => array_merge($c->credentials, ['access_token' => $t, 'refresh_token' => $r->json('refresh_token')])]);
            $c->putState(['token_refreshed_at' => now()->toIso8601String()]);
        }
    }
}
