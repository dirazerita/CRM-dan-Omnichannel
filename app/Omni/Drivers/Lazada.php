<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

/** Lazada IM, diambil berkala. Format mengikuti dokumen komunitas, belum diuji ke server asli. */
class Lazada extends Driver implements SellsGoods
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

    // ------------------------------------------------ pesanan dan stok

    private static function status(array $all): string
    {
        $s = array_map('strtolower', $all);

        return match (true) {
            $s && ! array_diff($s, ['canceled', 'cancelled']) => 'cancelled', in_array('unpaid', $s, true) => 'new',
            (bool) array_intersect($s, ['shipped', 'delivered', 'shipped_back', 'failed_delivery']) => 'shipped', $s && ! array_diff($s, ['confirmed', 'completed']) => 'completed', default => 'processing',
        };
    }

    public function orders(Carbon $since): iterable
    {
        $offset = 0;
        do {
            $d = $this->call('GET', '/orders/get', ['update_after' => $since->copy()->utc()->format('Y-m-d\TH:i:sP'), 'limit' => '50', 'offset' => (string) $offset, 'sort_by' => 'updated_at', 'sort_direction' => 'ASC']);
            $list = $d['orders'] ?? [];
            $ids = array_map(fn ($o) => (int) ($o['order_id'] ?? $o['order_number']), $list);
            $items = $ids ? collect($this->call('GET', '/orders/items/get', ['order_ids' => json_encode($ids)]))->keyBy(fn ($x) => (string) $x['order_id']) : collect();
            foreach ($list as $o) {
                $id = (string) ($o['order_id'] ?? $o['order_number']);
                $a = $o['address_shipping'] ?? [];
                $rows = $items[$id]['order_items'] ?? [];
                $st = self::status($o['statuses'] ?? []);
                yield ['id' => $id, 'status' => $st, 'raw' => implode(',', $o['statuses'] ?? []), 'paid' => $st !== 'new' && $st !== 'cancelled', 'buyer_id' => isset($rows[0]['buyer_id']) ? (string) $rows[0]['buyer_id'] : null, 'buyer' => trim(($o['customer_first_name'] ?? '').' '.($o['customer_last_name'] ?? '')) ?: null,
                    'name' => trim(($a['first_name'] ?? '').' '.($a['last_name'] ?? '')) ?: null, 'phone' => $a['phone'] ?? null, 'address' => collect(['address1', 'address2', 'address3', 'address4', 'address5'])->map(fn ($k) => $a[$k] ?? null)->filter()->implode(', ') ?: null, 'city' => $a['city'] ?? null,
                    'total' => (float) str_replace(',', '', (string) ($o['price'] ?? 0)) + (float) ($o['shipping_fee'] ?? 0), 'shipping' => (float) ($o['shipping_fee'] ?? 0), 'courier' => $rows[0]['shipment_provider'] ?? null, 'awb' => $rows[0]['tracking_code'] ?? null, 'at' => isset($o['created_at']) ? Carbon::parse($o['created_at']) : null,
                    'items' => collect($rows)->groupBy('sku_id')->map(fn ($g) => ['item_id' => (string) ($g[0]['product_id'] ?? ''), 'model_id' => (string) $g[0]['sku_id'], 'sku' => $g[0]['sku'] ?? null, 'name' => trim($g[0]['name'].' '.($g[0]['variation'] ?? '')), 'qty' => $g->count(), 'price' => (float) ($g[0]['paid_price'] ?? $g[0]['item_price'] ?? 0)])->values()->all()];
            }
            $offset += 50;
        } while (count($list) === 50);
    }

    public function listings(): iterable
    {
        $offset = 0;
        do {
            $d = $this->call('GET', '/products/get', ['filter' => 'live', 'limit' => '50', 'offset' => (string) $offset]);
            $list = $d['products'] ?? [];
            foreach ($list as $p) {
                foreach ($p['skus'] ?? [] as $x) {
                    yield ['item_id' => (string) $p['item_id'], 'model_id' => (string) ($x['SkuId'] ?? ''), 'sku' => $x['SellerSku'] ?? null, 'name' => $p['attributes']['name'] ?? 'Produk Lazada', 'price' => (float) ($x['price'] ?? 0), 'stock' => isset($x['quantity']) ? (int) $x['quantity'] : null];
                }
            }
            $offset += 50;
        } while (count($list) === 50);
    }

    public function pushStock(\App\Models\ProductLink $link, int $stock): void
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES);
        $this->call('POST', '/product/price_quantity/update', ['payload' => '<Request><Product><Skus><Sku><ItemId>'.$e($link->item_id).'</ItemId><SkuId>'.$e($link->model_id).'</SkuId><SellerSku>'.$e($link->sku).'</SellerSku><Quantity>'.$stock.'</Quantity></Sku></Skus></Product></Request>']);
    }
}
