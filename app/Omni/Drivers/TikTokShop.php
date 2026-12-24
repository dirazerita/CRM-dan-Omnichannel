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
class TikTokShop extends Driver implements SellsGoods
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
        $path = str_starts_with($path, '/order/') || str_starts_with($path, '/product/') ? $path : '/customer_service/202309'.$path;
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

    // ------------------------------------------------ pesanan dan stok

    private const ORDER = ['UNPAID' => 'new', 'ON_HOLD' => 'processing', 'AWAITING_SHIPMENT' => 'processing', 'PARTIALLY_SHIPPING' => 'processing', 'AWAITING_COLLECTION' => 'processing', 'IN_TRANSIT' => 'shipped', 'DELIVERED' => 'shipped', 'COMPLETED' => 'completed', 'CANCELLED' => 'cancelled'];

    public function orders(Carbon $since): iterable
    {
        $next = null;
        do {
            $d = $this->call('POST', '/order/202309/orders/search', ['update_time_ge' => $since->timestamp], array_filter(['page_size' => 50, 'page_token' => $next]));
            foreach ($d['orders'] ?? [] as $o) {
                $a = $o['recipient_address'] ?? [];
                // Tiap baris adalah satu buah barang; gabungkan yang SKU-nya sama.
                $items = collect($o['line_items'] ?? [])->groupBy('sku_id')->map(fn ($g) => ['item_id' => (string) $g[0]['product_id'], 'model_id' => (string) $g[0]['sku_id'], 'sku' => $g[0]['seller_sku'] ?? null, 'name' => trim($g[0]['product_name'].' '.($g[0]['sku_name'] ?? '')), 'qty' => $g->count(), 'price' => (float) ($g[0]['sale_price'] ?? 0)])->values()->all();
                yield ['id' => (string) $o['id'], 'status' => self::ORDER[$o['status']] ?? 'processing', 'raw' => $o['status'], 'paid' => $o['status'] !== 'UNPAID' && ! ($o['status'] === 'CANCELLED' && empty($o['paid_time'])),
                    'buyer_id' => $o['user_id'] ?? null, 'buyer' => $a['name'] ?? null, 'name' => $a['name'] ?? null, 'phone' => $a['phone_number'] ?? null, 'address' => $a['full_address'] ?? null, 'city' => collect($a['district_info'] ?? [])->firstWhere('address_level_name', 'City')['address_name'] ?? null,
                    'total' => (float) ($o['payment']['total_amount'] ?? 0), 'shipping' => (float) ($o['payment']['shipping_fee'] ?? 0), 'courier' => $o['shipping_provider'] ?? null, 'awb' => $o['tracking_number'] ?? null, 'at' => isset($o['create_time']) ? Carbon::createFromTimestamp($o['create_time']) : null, 'items' => $items];
            }
            $next = $d['next_page_token'] ?? null;
        } while ($next);
    }

    public function listings(): iterable
    {
        $next = null;
        do {
            $d = $this->call('POST', '/product/202309/products/search', ['status' => 'ACTIVATE'], array_filter(['page_size' => 100, 'page_token' => $next]));
            foreach ($d['products'] ?? [] as $p) {
                foreach ($p['skus'] ?? [] as $x) {
                    yield ['item_id' => (string) $p['id'], 'model_id' => (string) $x['id'], 'sku' => $x['seller_sku'] ?? null, 'name' => $p['title'], 'price' => (float) ($x['price']['sale_price'] ?? $x['price']['tax_exclusive_price'] ?? 0), 'stock' => array_sum(array_column($x['inventory'] ?? [], 'quantity')), 'meta' => ['warehouse_id' => $x['inventory'][0]['warehouse_id'] ?? null]];
                }
            }
            $next = $d['next_page_token'] ?? null;
        } while ($next);
    }

    public function pushStock(\App\Models\ProductLink $link, int $stock): void
    {
        $this->call('POST', '/product/202309/products/'.$link->item_id.'/inventory/update', ['skus' => [['id' => $link->model_id, 'inventory' => [array_filter(['warehouse_id' => $link->meta['warehouse_id'] ?? null]) + ['quantity' => $stock]]]]]);
    }
}
