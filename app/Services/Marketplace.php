<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\ContactIdentity;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductLink;
use App\Omni\Drivers\SellsGoods;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Pesanan marketplace masuk ke daftar pesanan, dan stok di sini dikirim balik ke marketplace. */
class Marketplace
{
    public const TYPES = ['shopee', 'tiktokshop', 'lazada'];

    public static function run(): int
    {
        $n = 0;
        foreach (Channel::whereIn('type', self::TYPES)->where('is_active', true)->where('is_demo', false)->get() as $ch) {
            try {
                if ($ch->setting('sync_orders') && now()->subMinutes(5)->gte($ch->state['orders_checked'] ?? '2000-01-01')) {
                    $n += self::pull($ch);
                }
                if ($ch->setting('sync_stock')) {
                    $n += self::push($ch);
                }
            } catch (\Throwable $e) {
                report($e);
                $ch->putState(['market_error' => Str::limit($e->getMessage(), 250), 'orders_checked' => now()->toIso8601String()]);
            }
        }

        return $n;
    }

    private static function driver(Channel $ch): SellsGoods
    {
        $d = $ch->driver();
        abort_unless($d instanceof SellsGoods, 422, 'Kanal ini masih demo atau tidak punya pesanan marketplace.');

        return $d;
    }

    public static function pull(Channel $ch): int
    {
        $start = now();
        $since = \Carbon\Carbon::parse($ch->state['orders_since'] ?? now()->subDays(3));
        $n = 0;
        foreach (self::driver($ch)->orders($since) as $x) {
            self::import($ch, $x);
            $n++;
        }
        // Mundur sedikit supaya pesanan yang berubah saat penarikan tidak terlewat.
        $ch->putState(['orders_since' => $start->subMinutes(10)->toIso8601String(), 'orders_checked' => now()->toIso8601String(), 'market_error' => null]);

        return $n;
    }

    public static function import(Channel $ch, array $x): Order
    {
        $o = Order::where('channel_id', $ch->id)->where('external_id', $x['id'])->first();
        if (! $o) {
            $contact = self::buyer($ch, $x);
            $items = array_map(function ($i) use ($ch) {
                [$p, $v] = self::match($ch, $i);

                return ['product_id' => $p?->id, 'variant_id' => $v?->id, 'name' => Str::limit($i['name'], 180), 'qty' => $i['qty'], 'price' => $i['price']];
            }, $x['items'] ?: [['item_id' => '', 'model_id' => '', 'sku' => null, 'name' => 'Pesanan '.$ch->name, 'qty' => 1, 'price' => $x['total'] - $x['shipping']]]);
            $c = $contact?->conversations()->where('channel_id', $ch->id)->latest('id')->first();
            $o = Orders::create($contact, $items, ['trusted' => true, 'loose' => true, 'source' => 'marketplace', 'channel_id' => $ch->id, 'external_id' => $x['id'], 'external_status' => $x['raw'], 'conversation_id' => $c?->id, 'shipping_cost' => $x['shipping'],
                'ship_name' => $x['name'], 'ship_phone' => $x['phone'] ? Str::limit($x['phone'], 30, '') : null, 'ship_address' => $x['address'], 'ship_city' => $x['city'], 'courier' => $x['courier'], 'awb' => $x['awb']]);
            // Angka yang dibayar pembeli ditentukan marketplace (voucher, subsidi), jadi itu yang dipakai.
            $o->update(['total' => $x['total'], 'tax' => 0, 'discount' => max(0, $o->subtotal + $o->shipping_cost - $x['total'])] + ($x['at'] ? ['created_at' => $x['at']] : []));
        }
        $o->update(array_filter(['external_status' => $x['raw'], 'courier' => $x['courier'], 'awb' => $x['awb']]));
        if ($x['paid'] && $o->payment_status === 'unpaid' && $o->status !== 'cancelled') {
            Orders::markPaid($o);
        }
        $rank = ['new' => 0, 'processing' => 1, 'shipped' => 2, 'completed' => 3, 'cancelled' => 4];
        if ($rank[$x['status']] > $rank[$o->fresh()->status] && $x['status'] !== 'processing') {
            Orders::setStatus($o->fresh(['items', 'contact', 'conversation']), $x['status']);
        }

        return $o->fresh();
    }

    private static function buyer(Channel $ch, array $x): ?Contact
    {
        if (! $x['buyer_id'] && ! $x['buyer']) {
            return null;
        }
        $key = $x['buyer_id'] ?: 'pembeli:'.$x['buyer'];
        $id = ContactIdentity::where('channel_id', $ch->id)->where('external_id', $key)->first();
        if ($id) {
            return $id->contact;
        }
        // Nomor dan alamat pembeli disamarkan marketplace, jadi tidak disimpan ke kontak.
        $k = Contact::create(['name' => Str::limit($x['buyer'] ?: 'Pembeli '.$ch->name, 140, ''), 'source' => $ch->type]);
        ContactIdentity::create(['contact_id' => $k->id, 'channel_id' => $ch->id, 'channel_type' => $ch->type, 'external_id' => $key, 'username' => $x['buyer']]);

        return $k;
    }

    /** @return array{0:?Product,1:?\App\Models\ProductVariant} */
    private static function match(Channel $ch, array $i): array
    {
        $l = ProductLink::where('channel_id', $ch->id)->where('item_id', $i['item_id'])->where('model_id', $i['model_id'])->first();
        if ($l?->product) {
            return [$l->product, $l->variant];
        }

        return Catalog::bySku($i['sku'] ?? null);
    }

    /** Ambil daftar barang di marketplace, lalu pasangkan otomatis yang SKU-nya sama. */
    public static function listings(Channel $ch): array
    {
        $n = $matched = 0;
        foreach (self::driver($ch)->listings() as $x) {
            $l = ProductLink::firstOrNew(['channel_id' => $ch->id, 'item_id' => $x['item_id'], 'model_id' => $x['model_id']]);
            $l->fill(['sku' => $x['sku'], 'name' => Str::limit($x['name'], 240), 'price' => $x['price'], 'remote_stock' => $x['stock'], 'meta' => $x['meta'] ?? $l->meta]);
            if (! $l->product_id) {
                [$p, $v] = Catalog::bySku($x['sku']);
                $l->fill(['product_id' => $p?->id, 'variant_id' => $v?->id]);
            }
            $l->save();
            $n++;
            $matched += $l->product_id ? 1 : 0;
        }

        return [$n, $matched];
    }

    /** Stok yang berbeda dengan marketplace dikirim, paling banyak 40 barang sekali jalan. */
    public static function push(Channel $ch): int
    {
        $n = 0;
        $links = ProductLink::where('channel_id', $ch->id)->whereNotNull('product_id')->with('product', 'variant')->where(fn ($q) => $q->whereNull('error')->orWhere('updated_at', '<', now()->subHour()))->get()
            ->filter(fn ($l) => $l->product && ($h = $l->variant ?? $l->product)->stock !== null && max(0, $h->stock) !== $l->remote_stock)->take(40);
        foreach ($links as $l) {
            $stock = max(0, ($l->variant ?? $l->product)->stock);
            try {
                self::driver($ch)->pushStock($l, $stock);
                $l->update(['remote_stock' => $stock, 'pushed_at' => now(), 'error' => null]);
                $n++;
            } catch (\Throwable $e) {
                report($e);
                $l->update(['error' => Str::limit($e->getMessage(), 240)]);
                $l->touch();
            }
        }

        return $n;
    }

    /** Pesanan pura-pura untuk mencoba alurnya di kanal demo. */
    public static function sample(Channel $ch): Order
    {
        abort_unless($ch->is_demo && in_array($ch->type, self::TYPES, true), 404);
        $rows = Product::where('is_active', true)->with('variants')->inRandomOrder()->limit(2)->get()->map(function ($p) {
            $v = $p->variants->where('is_active', true)->first();

            return ['item_id' => '', 'model_id' => '', 'sku' => $v ? $v->sku : $p->sku, 'name' => $p->name.($v ? ' - '.$v->name : ''), 'qty' => random_int(1, 2), 'price' => (float) ($v->price ?? $p->price)];
        })->all();
        abort_unless($rows, 422, 'Tambahkan produk dulu.');
        $sub = array_sum(array_map(fn ($r) => $r['qty'] * $r['price'], $rows));

        return DB::transaction(fn () => self::import($ch, ['id' => 'CONTOH-'.Str::upper(Str::random(8)), 'status' => 'processing', 'raw' => 'READY_TO_SHIP', 'paid' => true, 'buyer_id' => 'contoh-'.Str::random(6), 'buyer' => 'pembeli_contoh', 'name' => 'Pembeli Contoh', 'phone' => null, 'address' => 'Jl. Contoh No. 1', 'city' => 'Jakarta Selatan',
            'total' => $sub + 12000, 'shipping' => 12000, 'courier' => 'SPX Standard', 'awb' => null, 'at' => null, 'items' => $rows]));
    }
}
