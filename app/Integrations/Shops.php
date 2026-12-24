<?php

namespace App\Integrations;

use App\Models\AppInstall;
use App\Models\Order;
use App\Models\Product;
use App\Services\Catalog as Goods;
use App\Services\Orders;
use App\Services\Visitors;
use App\Support\Phone;
use App\Support\SafeHttp;
use Illuminate\Support\Str;
use RuntimeException;

/** WooCommerce dan Shopify: tarik produk dan pesanan, kirim balik stok. Barang dicocokkan lewat SKU. */
class Shops
{
    private const SHOPIFY = '2026-07';

    public static function run(): int
    {
        $n = 0;
        foreach (AppInstall::where('is_active', true)->whereIn('app', ['woocommerce', 'shopify'])->get() as $a) {
            if (now()->subMinutes(10)->lt($a->state['checked'] ?? '2000-01-01')) {
                continue;
            }
            try {
                $n += self::orders($a) + self::stock($a);
                $a->update(['last_error' => null, 'last_run_at' => now(), 'runs' => $a->runs + 1]);
            } catch (\Throwable $e) {
                $a->update(['last_error' => Str::limit($e->getMessage(), 480), 'last_run_at' => now()]);
            }
            self::state($a, ['checked' => now()->toIso8601String()]);
        }

        return $n;
    }

    private static function state(AppInstall $a, array $x): void
    {
        $a->update(['state' => array_merge($a->state ?? [], $x)]);
    }

    private static function woo(AppInstall $a, string $method, string $path, array $data = []): \Illuminate\Http\Client\Response
    {
        $base = rtrim((string) $a->value('url'), '/');
        // Kunci dikirim di setiap permintaan, jadi alamat tanpa HTTPS ditolak.
        if (! str_starts_with($base, 'https://')) {
            throw new RuntimeException('Alamat toko harus memakai https://');
        }
        $u = $base.'/wp-json/wc/v3/'.$path;
        $r = SafeHttp::to($u)->withBasicAuth((string) $a->value('key'), (string) $a->value('secret'))->acceptJson()->{$method}($u, $data);
        if ($r->failed() || $r->redirect() || ! is_array($r->json())) {
            throw new RuntimeException('WooCommerce menolak: '.Str::limit((string) ($r->json('message') ?? 'kode '.$r->status()), 200));
        }

        return $r;
    }

    private static function shopify(AppInstall $a, string $query, array $vars = []): array
    {
        $shop = Str::lower(trim((string) $a->value('shop')));
        $shop = str_contains($shop, '.') ? $shop : $shop.'.myshopify.com';
        if (! preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/', $shop)) {
            throw new RuntimeException('Nama toko Shopify harus berakhiran .myshopify.com');
        }
        $u = "https://{$shop}/admin/api/".self::SHOPIFY.'/graphql.json';
        $r = SafeHttp::to($u)->withHeaders(['X-Shopify-Access-Token' => (string) $a->value('token')])->acceptJson()->post($u, ['query' => $query, 'variables' => (object) $vars]);
        if ($r->failed() || $r->json('errors') || ! $r->json('data')) {
            throw new RuntimeException('Shopify menolak: '.Str::limit((string) ($r->json('errors.0.message') ?? (is_string($r->json('errors')) ? $r->json('errors') : 'kode '.$r->status())), 200));
        }

        return $r->json('data');
    }

    /** @return iterable<array{id:string,name:string,text:string,rows:list<array{ref:array,name:string,sku:?string,price:float,stock:?int}>}> */
    private static function goods(AppInstall $a): iterable
    {
        if ($a->app === 'woocommerce') {
            for ($page = 1; $page <= 50; $page++) {
                $list = self::woo($a, 'get', 'products', ['per_page' => 50, 'page' => $page, 'status' => 'publish'])->json();
                foreach ($list as $p) {
                    $row = fn ($x, $ref, $name) => ['ref' => $ref, 'name' => $name, 'sku' => $x['sku'] ?: null, 'price' => (float) ($x['price'] ?: 0), 'stock' => ! empty($x['manage_stock']) ? (int) $x['stock_quantity'] : null];
                    $rows = ($p['type'] ?? '') === 'variable'
                        ? array_map(fn ($v) => $row($v, ['p' => $p['id'], 'v' => $v['id']], collect($v['attributes'] ?? [])->pluck('option')->join(' / ') ?: '#'.$v['id']), self::woo($a, 'get', "products/{$p['id']}/variations", ['per_page' => 100])->json())
                        : [$row($p, ['p' => $p['id']], '')];
                    yield ['id' => (string) $p['id'], 'name' => $p['name'], 'text' => strip_tags((string) ($p['short_description'] ?: $p['description'])), 'rows' => $rows];
                }
                if (count($list) < 50) {
                    return;
                }
            }

            return;
        }
        $after = null;
        for ($i = 0; $i < 60; $i++) {
            $d = self::shopify($a, 'query($after:String){products(first:40,after:$after,query:"status:active"){pageInfo{hasNextPage endCursor} nodes{id title description variants(first:100){nodes{title sku price inventoryQuantity inventoryItem{id tracked}}}}}}', ['after' => $after])['products'];
            foreach ($d['nodes'] as $p) {
                $v = $p['variants']['nodes'];
                yield ['id' => $p['id'], 'name' => $p['title'], 'text' => (string) $p['description'], 'rows' => array_map(fn ($x) => ['ref' => ['item' => $x['inventoryItem']['id']], 'name' => count($v) > 1 ? $x['title'] : '', 'sku' => $x['sku'] ?: null, 'price' => (float) $x['price'], 'stock' => $x['inventoryItem']['tracked'] ? (int) $x['inventoryQuantity'] : null], $v)];
            }
            if (! $d['pageInfo']['hasNextPage']) {
                return;
            }
            $after = $d['pageInfo']['endCursor'];
        }
    }

    /** Tarik produk: yang SKU-nya sudah ada hanya dipasangkan, yang belum ada dibuat. @return array{new:int,linked:int,skipped:int} */
    public static function products(AppInstall $a): array
    {
        $new = $linked = $skipped = 0;
        $map = $a->state['map'] ?? [];
        foreach (self::goods($a) as $g) {
            $with = array_values(array_filter($g['rows'], fn ($r) => $r['sku']));
            $skipped += count($g['rows']) - count($with);
            $fresh = array_filter($with, fn ($r) => ! Goods::bySku($r['sku'])[0]);
            if ($with && count($fresh) === count($with)) {
                $many = count($with) > 1 || $with[0]['name'] !== '';
                $p = Product::create(['name' => Str::limit($g['name'], 180, ''), 'sku' => $many ? null : $with[0]['sku'], 'price' => min(array_column($with, 'price')), 'description' => Str::limit($g['text'], 2000), 'stock' => $many ? null : $with[0]['stock']]);
                foreach ($many ? $with : [] as $i => $r) {
                    $p->variants()->create(['workspace_id' => $p->workspace_id, 'name' => Str::limit($r['name'] ?: $r['sku'], 100, ''), 'sku' => $r['sku'], 'price' => $r['price'], 'stock' => $r['stock'], 'position' => $i]);
                }
                if ($many) {
                    $all = collect($with)->pluck('stock');
                    $p->update(['stock' => $all->containsStrict(null) ? null : $all->sum()]);
                }
                $new++;
            }
            foreach ($with as $r) {
                if (Goods::bySku($r['sku'])[0]) {
                    $map[$r['sku']] = ['ref' => $r['ref'], 'sent' => $r['stock']];
                    $linked++;
                }
            }
        }
        self::state($a, ['map' => $map, 'products_at' => now()->toIso8601String()]);

        return ['new' => $new, 'linked' => $linked, 'skipped' => $skipped];
    }

    public static function orders(AppInstall $a): int
    {
        $start = now();
        $since = $a->state['since'] ?? now()->subDays(3)->toIso8601String();
        $n = 0;
        foreach ($a->app === 'woocommerce' ? self::wooOrders($a, $since) : self::shopifyOrders($a, $since) as $x) {
            self::import($a, $x);
            $n++;
        }
        self::state($a, ['since' => $start->subMinutes(5)->utc()->toIso8601String()]);

        return $n;
    }

    private static function wooOrders(AppInstall $a, string $since): iterable
    {
        for ($page = 1; $page <= 20; $page++) {
            $list = self::woo($a, 'get', 'orders', ['modified_after' => $since, 'dates_are_gmt' => 'true', 'per_page' => 50, 'page' => $page, 'orderby' => 'date', 'order' => 'asc'])->json();
            foreach ($list as $o) {
                if (in_array($o['status'], ['checkout-draft', 'trash'], true)) {
                    continue;
                }
                $b = $o['billing'];
                $s = array_filter($o['shipping'] ?? []) ?: $b;
                yield ['id' => (string) $o['id'], 'number' => $o['number'], 'status' => ['completed' => 'completed', 'cancelled' => 'cancelled', 'refunded' => 'cancelled', 'failed' => 'cancelled'][$o['status']] ?? 'processing', 'raw' => $o['status'], 'paid' => ! empty($o['date_paid_gmt']) || in_array($o['status'], ['processing', 'completed'], true),
                    'total' => (float) $o['total'], 'shipping' => (float) $o['shipping_total'], 'name' => trim($b['first_name'].' '.$b['last_name']), 'phone' => $b['phone'] ?? null, 'email' => $b['email'] ?? null, 'address' => trim(($s['address_1'] ?? '').' '.($s['address_2'] ?? '')), 'city' => $s['city'] ?? null, 'awb' => null, 'courier' => null,
                    'items' => array_map(fn ($i) => ['name' => $i['name'], 'sku' => $i['sku'] ?: null, 'qty' => (float) $i['quantity'], 'price' => (float) $i['total'] / max(1, (float) $i['quantity'])], $o['line_items'])];
            }
            if (count($list) < 50) {
                return;
            }
        }
    }

    private static function shopifyOrders(AppInstall $a, string $since): iterable
    {
        $after = null;
        for ($i = 0; $i < 20; $i++) {
            $d = self::shopify($a, 'query($after:String,$q:String){orders(first:40,after:$after,query:$q,sortKey:UPDATED_AT){pageInfo{hasNextPage endCursor} nodes{id name displayFinancialStatus displayFulfillmentStatus cancelledAt email phone totalPriceSet{shopMoney{amount}} totalShippingPriceSet{shopMoney{amount}} shippingAddress{name phone address1 address2 city} fulfillments(first:1){trackingInfo{number company}} lineItems(first:100){nodes{title variantTitle sku quantity originalUnitPriceSet{shopMoney{amount}}}}}}}', ['after' => $after, 'q' => "updated_at:>='{$since}'"])['orders'];
            foreach ($d['nodes'] as $o) {
                $s = $o['shippingAddress'] ?? [];
                $t = $o['fulfillments'][0]['trackingInfo'][0] ?? [];
                yield ['id' => $o['id'], 'number' => $o['name'], 'status' => $o['cancelledAt'] ? 'cancelled' : ($o['displayFulfillmentStatus'] === 'FULFILLED' ? 'shipped' : 'processing'), 'raw' => $o['displayFulfillmentStatus'], 'paid' => in_array($o['displayFinancialStatus'], ['PAID', 'PARTIALLY_REFUNDED'], true),
                    'total' => (float) $o['totalPriceSet']['shopMoney']['amount'], 'shipping' => (float) ($o['totalShippingPriceSet']['shopMoney']['amount'] ?? 0), 'name' => $s['name'] ?? '', 'phone' => $o['phone'] ?? $s['phone'] ?? null, 'email' => $o['email'] ?? null, 'address' => trim(($s['address1'] ?? '').' '.($s['address2'] ?? '')), 'city' => $s['city'] ?? null, 'awb' => $t['number'] ?? null, 'courier' => $t['company'] ?? null,
                    'items' => array_map(fn ($i) => ['name' => trim($i['title'].($i['variantTitle'] ? ' - '.$i['variantTitle'] : '')), 'sku' => $i['sku'] ?: null, 'qty' => (float) $i['quantity'], 'price' => (float) $i['originalUnitPriceSet']['shopMoney']['amount']], $o['lineItems']['nodes'])];
            }
            if (! $d['pageInfo']['hasNextPage']) {
                return;
            }
            $after = $d['pageInfo']['endCursor'];
        }
    }

    public static function import(AppInstall $a, array $x): Order
    {
        $o = Order::where('source', $a->app)->where('external_id', $x['id'])->first();
        if (! $o) {
            if ($x['status'] === 'cancelled') {
                return new Order;
            }
            $k = Phone::normalize($x['phone']) || filter_var($x['email'], FILTER_VALIDATE_EMAIL) ? Visitors::contact($x['name'] ?: null, $x['phone'], filter_var($x['email'], FILTER_VALIDATE_EMAIL) ?: null, $a->app, ['address' => $x['address'], 'city' => $x['city']]) : null;
            $items = array_map(function ($i) {
                [$p, $v] = Goods::bySku($i['sku']);

                return ['product_id' => $p?->id, 'variant_id' => $v?->id, 'name' => Str::limit($i['name'], 180), 'qty' => $i['qty'], 'price' => $i['price']];
            }, $x['items']) ?: [['name' => 'Pesanan '.$x['number'], 'qty' => 1, 'price' => $x['total'] - $x['shipping']]];
            $o = Orders::create($k, $items, ['trusted' => true, 'loose' => true, 'source' => $a->app, 'external_id' => $x['id'], 'external_status' => $x['raw'], 'shipping_cost' => $x['shipping'], 'note' => 'Nomor di toko: '.$x['number'],
                'ship_name' => $x['name'] ?: null, 'ship_phone' => $x['phone'] ? Str::limit($x['phone'], 30, '') : null, 'ship_address' => $x['address'] ?: null, 'ship_city' => $x['city'], 'courier' => $x['courier'], 'awb' => $x['awb']]);
            $o->update(['total' => $x['total'], 'tax' => 0, 'discount' => max(0, $o->subtotal + $o->shipping_cost - $x['total'])]);
            // Stok di toko asal sudah berkurang sendiri, jadi angka terakhir yang dikirim ikut disamakan.
            $map = $a->state['map'] ?? [];
            foreach ($x['items'] as $i) {
                if ($i['sku'] && isset($map[$i['sku']]['sent'])) {
                    $map[$i['sku']]['sent'] -= (int) $i['qty'];
                }
            }
            self::state($a, ['map' => $map]);
        }
        $o->update(array_filter(['external_status' => $x['raw'], 'courier' => $x['courier'], 'awb' => $x['awb']]));
        if ($x['paid'] && $o->payment_status === 'unpaid' && $o->status !== 'cancelled') {
            Orders::markPaid($o);
        }
        $rank = ['new' => 0, 'processing' => 1, 'shipped' => 2, 'completed' => 3, 'cancelled' => 4];
        if ($x['status'] !== 'processing' && $rank[$x['status']] > $rank[$o->fresh()->status]) {
            Orders::setStatus($o->fresh(['items', 'contact', 'conversation']), $x['status']);
        }

        return $o->fresh();
    }

    /** Kirim stok yang berubah saja. */
    public static function stock(AppInstall $a): int
    {
        $map = $a->fresh()->state['map'] ?? [];
        if (! $a->value('sync_stock') || ! $map) {
            return 0;
        }
        $n = 0;
        $loc = null;
        foreach ($map as $sku => $m) {
            [$p, $v] = Goods::bySku((string) $sku);
            $now = $p ? ($v ?? $p)->stock : null;
            if ($now === null || $now === $m['sent']) {
                continue;
            }
            $now = max(0, (int) $now);
            if ($a->app === 'woocommerce') {
                self::woo($a, 'put', 'products/'.$m['ref']['p'].(isset($m['ref']['v']) ? '/variations/'.$m['ref']['v'] : ''), ['manage_stock' => true, 'stock_quantity' => $now]);
            } else {
                $loc ??= self::shopify($a, '{locations(first:1){nodes{id}}}')['locations']['nodes'][0]['id'] ?? throw new RuntimeException('Toko Shopify belum punya lokasi stok.');
                $e = self::shopify($a, 'mutation($i:InventorySetQuantitiesInput!){inventorySetQuantities(input:$i){userErrors{message}}}', ['i' => ['name' => 'available', 'reason' => 'correction', 'ignoreCompareQuantity' => true, 'quantities' => [['inventoryItemId' => $m['ref']['item'], 'locationId' => $loc, 'quantity' => $now]]]])['inventorySetQuantities']['userErrors'];
                if ($e) {
                    throw new RuntimeException('Shopify menolak stok '.$sku.': '.$e[0]['message']);
                }
            }
            $map[$sku]['sent'] = $now;
            self::state($a, ['map' => $map]);
            if (++$n >= 60) {
                break;
            }
        }

        return $n;
    }
}
