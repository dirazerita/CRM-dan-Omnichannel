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
class Shopee extends Driver implements SellsGoods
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

    // ------------------------------------------------ pesanan dan stok

    private const ORDER = ['UNPAID' => 'new', 'READY_TO_SHIP' => 'processing', 'PROCESSED' => 'processing', 'RETRY_SHIP' => 'processing', 'SHIPPED' => 'shipped', 'TO_CONFIRM_RECEIVE' => 'shipped', 'TO_RETURN' => 'shipped', 'IN_CANCEL' => 'processing', 'COMPLETED' => 'completed', 'CANCELLED' => 'cancelled'];

    public function orders(Carbon $since): iterable
    {
        $cursor = '';
        // Shopee membatasi rentang pencarian 15 hari.
        $from = max($since->timestamp, now()->subDays(14)->timestamp);
        do {
            $d = $this->call('GET', 'order/get_order_list', ['time_range_field' => 'update_time', 'time_from' => $from, 'time_to' => time(), 'page_size' => 50, 'cursor' => $cursor]);
            $ids = array_column($d['order_list'] ?? [], 'order_sn');
            if ($ids) {
                $x = $this->call('GET', 'order/get_order_detail', ['order_sn_list' => implode(',', $ids), 'response_optional_fields' => 'buyer_user_id,buyer_username,recipient_address,item_list,total_amount,shipping_carrier,actual_shipping_fee,estimated_shipping_fee,pay_time,package_list']);
                foreach ($x['order_list'] ?? [] as $o) {
                    $a = $o['recipient_address'] ?? [];
                    yield ['id' => (string) $o['order_sn'], 'status' => self::ORDER[$o['order_status']] ?? 'processing', 'raw' => $o['order_status'], 'paid' => $o['order_status'] !== 'UNPAID' && ! ($o['order_status'] === 'CANCELLED' && empty($o['pay_time'])),
                        'buyer_id' => isset($o['buyer_user_id']) ? (string) $o['buyer_user_id'] : null, 'buyer' => $o['buyer_username'] ?? null, 'name' => $a['name'] ?? null, 'phone' => $a['phone'] ?? null, 'address' => $a['full_address'] ?? null, 'city' => $a['city'] ?? null,
                        'total' => (float) ($o['total_amount'] ?? 0), 'shipping' => (float) ($o['actual_shipping_fee'] ?? $o['estimated_shipping_fee'] ?? 0), 'courier' => $o['shipping_carrier'] ?? null, 'awb' => null, 'at' => isset($o['create_time']) ? Carbon::createFromTimestamp($o['create_time']) : null,
                        'items' => array_map(fn ($i) => ['item_id' => (string) $i['item_id'], 'model_id' => ! empty($i['model_id']) ? (string) $i['model_id'] : '', 'sku' => ($i['model_sku'] ?? '') ?: ($i['item_sku'] ?? null), 'name' => trim($i['item_name'].' '.($i['model_name'] ?? '')), 'qty' => (int) $i['model_quantity_purchased'], 'price' => (float) ($i['model_discounted_price'] ?? $i['model_original_price'] ?? 0)], $o['item_list'] ?? [])];
                }
            }
            $cursor = $d['next_cursor'] ?? '';
        } while (! empty($d['more']) && $cursor !== '');
    }

    public function listings(): iterable
    {
        $offset = 0;
        do {
            $d = $this->call('GET', 'product/get_item_list', ['offset' => $offset, 'page_size' => 50, 'item_status' => 'NORMAL']);
            $ids = array_column($d['item'] ?? [], 'item_id');
            $list = $ids ? $this->call('GET', 'product/get_item_base_info', ['item_id_list' => implode(',', $ids)])['item_list'] ?? [] : [];
            foreach ($list as $i) {
                if (empty($i['has_model'])) {
                    yield ['item_id' => (string) $i['item_id'], 'model_id' => '', 'sku' => $i['item_sku'] ?? null, 'name' => $i['item_name'], 'price' => (float) ($i['price_info'][0]['current_price'] ?? 0), 'stock' => $i['stock_info_v2']['summary_info']['total_available_stock'] ?? null];

                    continue;
                }
                $m = $this->call('GET', 'product/get_model_list', ['item_id' => $i['item_id']]);
                foreach ($m['model'] ?? [] as $x) {
                    $name = $x['model_name'] ?? collect($x['tier_index'] ?? [])->map(fn ($n, $t) => $m['tier_variation'][$t]['option_list'][$n]['option'] ?? '')->implode(', ');
                    yield ['item_id' => (string) $i['item_id'], 'model_id' => (string) $x['model_id'], 'sku' => $x['model_sku'] ?? null, 'name' => $i['item_name'].' - '.$name, 'price' => (float) ($x['price_info'][0]['current_price'] ?? 0), 'stock' => $x['stock_info_v2']['summary_info']['total_available_stock'] ?? null];
                }
            }
            $offset = (int) ($d['next_offset'] ?? 0);
        } while (! empty($d['has_next_page']) && $offset);
    }

    public function pushStock(\App\Models\ProductLink $link, int $stock): void
    {
        $d = $this->call('POST', 'product/update_stock', ['item_id' => (int) $link->item_id, 'stock_list' => [['model_id' => (int) ($link->model_id ?: 0), 'seller_stock' => [['stock' => $stock]]]]]);
        if ($f = $d['failure_list'][0] ?? null) {
            throw new ChannelException('Shopee: '.($f['failed_reason'] ?? 'stok ditolak'));
        }
    }
}
