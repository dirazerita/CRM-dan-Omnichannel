<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Survey;
use App\Models\Voucher;
use App\Omni\Outbound;
use App\Support\Template;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Orders
{
    public const SOURCES = ['manual' => 'Dicatat tim', 'chat' => 'Chat', 'toko' => 'Toko', 'whatsapp' => 'Katalog WhatsApp', 'penawaran' => 'Penawaran', 'api' => 'API', 'otomasi' => 'Otomasi', 'impor' => 'Impor', 'marketplace' => 'Marketplace', 'langganan' => 'Langganan', 'woocommerce' => 'WooCommerce', 'shopify' => 'Shopify', 'scalev' => 'Scalev', 'lynkid' => 'Lynk.id', 'mayar' => 'Mayar'];

    /**
     * @param  list<array{product_id?:?int,name?:string,qty:float|int,price?:float}>  $items
     * @param  array<string,mixed>  $data
     */
    public static function create(?Contact $contact, array $items, array $data = []): Order
    {
        $order = DB::transaction(function () use ($contact, $items, $data) {
            $rows = $need = $goods = [];
            foreach ($items as $i) {
                $qty = (float) $i['qty'];
                if ($qty <= 0) {
                    continue;
                }
                $p = ! empty($i['product_id']) ? Product::lockForUpdate()->find($i['product_id']) : null;
                $v = $p && ! empty($i['variant_id']) ? $p->variants()->lockForUpdate()->find($i['variant_id']) : null;
                if ($p && ! $v && $p->variants()->where('is_active', true)->exists() && empty($data['loose'])) {
                    throw ValidationException::withMessages(['items' => "Pilih variasi {$p->name} dulu."]);
                }
                $name = $p ? $p->name.($v ? ' - '.$v->name : '') : null;
                // Pesanan marketplace sudah terjadi di sana, jadi tetap dicatat walau stok di sini kurang.
                if ($p && empty($data['loose']) && ! ($v ?? $p)->inStock($qty + ($need[$p->id.':'.$v?->id] ?? 0))) {
                    throw ValidationException::withMessages(['items' => "Stok {$name} tinggal ".($v ?? $p)->stock.'.']);
                }
                $need[$p?->id.':'.$v?->id] = ($need[$p?->id.':'.$v?->id] ?? 0) + $qty;
                if (! $p && empty($i['name'])) {
                    continue;
                }
                // Harga selalu dari data produk; harga bebas hanya untuk baris tanpa produk atau bila petugas mengubahnya.
                $rows[] = ['product_id' => $p?->id, 'variant_id' => $v?->id, 'name' => ! empty($data['loose']) && ! empty($i['name']) ? $i['name'] : ($name ?? $i['name']), 'qty' => $qty, 'price' => (float) (! empty($data['trusted']) && isset($i['price']) ? $i['price'] : ($v?->price ?? $p?->price ?? $i['price'] ?? 0))];
                $goods[] = ['product' => $p, 'variant' => $v, 'qty' => $qty];
            }
            if (! $rows) {
                throw ValidationException::withMessages(['items' => 'Pesanan belum berisi barang.']);
            }
            $sub = array_sum(array_map(fn ($r) => $r['qty'] * $r['price'], $rows));
            [$disc, $code] = self::voucher($data['voucher_code'] ?? null, $sub);
            $points = 0;
            if (! empty($data['points_used']) && $contact && Loyalty::on()) {
                $points = min((int) $data['points_used'], $contact->points, Loyalty::pointValue() ? (int) floor(($sub - $disc) / Loyalty::pointValue()) : 0);
                $disc += $points * Loyalty::pointValue();
            }
            $disc += max(0, (float) (! empty($data['trusted']) ? $data['discount'] ?? 0 : 0));
            $disc = min($disc, $sub);
            $ship = max(0, (float) ($data['shipping_cost'] ?? 0));
            $tax = round(($sub - $disc) * (float) Tenant::setting('store.tax_rate', 0) / 100);
            $o = Order::create([
                'number' => self::number(), 'token' => Str::random(32), 'contact_id' => $contact?->id, 'user_id' => auth()->id(), 'subtotal' => $sub, 'discount' => $disc, 'shipping_cost' => $ship, 'tax' => $tax,
                'total' => $sub - $disc + $ship + $tax, 'voucher_code' => $code, 'points_used' => $points, 'warehouse_id' => $data['warehouse_id'] ?? Stock::pick($goods, $data['ship_city'] ?? null)?->id,
            ] + array_intersect_key($data, array_flip(['conversation_id', 'deal_id', 'source', 'ship_name', 'ship_phone', 'ship_address', 'ship_city', 'courier', 'courier_service', 'note', 'awb', 'channel_id', 'external_id', 'external_status', 'subscription_id'])));
            $o->items()->createMany($rows);
            Stock::sell($o, ($data['source'] ?? '') === 'marketplace' ? 'marketplace' : 'sale');
            if ($points) {
                Loyalty::add($contact, -$points, 'Dipakai di '.$o->number, $o);
            }

            return $o;
        });
        $order = $order->fresh(['items', 'contact']);
        Timelines::add($contact, 'order', 'Pesanan '.$order->number.' '.rupiah($order->total), url: route('orders.show', $order));
        EventBus::fire('order.created', ['order' => $order, 'conversation' => $order->conversation]);

        return $order;
    }

    private static function number(): string
    {
        do {
            $n = 'INV-'.now(tz())->format('ymd').'-'.Str::upper(Str::random(5));
        } while (Order::where('number', $n)->exists());

        return $n;
    }

    /** @return array{0:float,1:?string} */
    public static function voucher(?string $code, float $sub, bool $use = true): array
    {
        $code = Str::upper(trim((string) $code));
        if ($code === '') {
            return [0, null];
        }
        $v = Voucher::where('code', $code)->where('is_active', true)->lockForUpdate()->first();
        $today = now(tz())->toDateString();
        $bad = match (true) {
            ! $v => 'Kode voucher tidak ditemukan.',
            $v->starts_at && $v->starts_at->toDateString() > $today => 'Voucher belum berlaku.',
            $v->ends_at && $v->ends_at->toDateString() < $today => 'Voucher sudah berakhir.',
            $v->quota !== null && $v->used >= $v->quota => 'Kuota voucher habis.',
            $sub < $v->min_order => 'Minimal belanja '.rupiah($v->min_order).'.',
            default => null,
        };
        if ($bad) {
            throw ValidationException::withMessages(['voucher_code' => $bad]);
        }
        if ($use) {
            $v->increment('used');
        }
        $d = $v->type === 'percent' ? $sub * $v->value / 100 : (float) $v->value;

        return [min($sub, $v->max_discount ? min($d, (float) $v->max_discount) : $d), $code];
    }

    public static function markPaid(Order $o, ?Payment $p = null): void
    {
        $done = DB::transaction(function () use ($o) {
            $x = Order::lockForUpdate()->find($o->id);
            if ($x->payment_status === 'paid') {
                return false;
            }
            $x->update(['payment_status' => 'paid', 'paid_at' => now(), 'status' => $x->status === 'new' ? 'processing' : $x->status]);

            return true;
        });
        $o->refresh();
        if (! $done) {
            return;
        }
        if ($c = $o->contact) {
            $c->update(['orders_count' => $c->orders_count + 1, 'orders_total' => $c->orders_total + $o->total, 'last_order_at' => now()]);
            $o->update(['points_earned' => Loyalty::earn($o)]);
            if ($s = \App\Models\LifecycleStage::where('is_customer', true)->orderBy('position')->first()) {
                if (! $c->stage?->is_customer) {
                    Actions::setLifecycle($c, $s->id);
                }
            }
            Timelines::add($c, 'order', 'Pesanan '.$o->number.' lunas', url: route('orders.show', $o));
            if ($o->source !== 'demo') {
                Attribution::record($c, 'Purchase', $o->total);
            }
        }
        if ($o->deal && $o->deal->status === 'open') {
            Deals::close($o->deal, true);
        }
        if ($o->subscription_id) {
            Subscriptions::paid($o);
        }
        Courses::paid($o);
        self::notify($o, 'paid');
        EventBus::fire('order.paid', ['order' => $o, 'conversation' => $o->conversation]);
    }

    public static function setStatus(Order $o, string $status): void
    {
        if ($o->status === $status) {
            return;
        }
        if ($status === 'cancelled') {
            Stock::restore($o);
            if ($o->points_used && $o->contact) {
                Loyalty::add($o->contact, $o->points_used, 'Pengembalian poin '.$o->number, $o);
            }
        }
        $o->update(['status' => $status] + ($status === 'shipped' ? ['shipped_at' => now()] : []) + ($status === 'completed' ? ['completed_at' => now()] : []));
        self::notify($o, $status);
        if (in_array($status, ['shipped', 'completed'], true)) {
            EventBus::fire('order.'.$status, ['order' => $o, 'conversation' => $o->conversation]);
        }
        if ($status === 'completed' && $o->contact && ($s = Survey::where('trigger', 'order.completed')->where('is_active', true)->first())) {
            Surveys::send($s, $o->contact, $o->conversation, null, $o);
        }
    }

    /** Ingatkan pesanan yang belum dibayar, lalu batalkan bila lewat batas supaya stoknya kembali. */
    public static function chase(): int
    {
        $remind = (int) Tenant::setting('store.remind_hours', 0);
        $cancel = (int) Tenant::setting('store.cancel_hours', 0);
        $open = fn () => Order::where('status', 'new')->where('payment_status', 'unpaid')->whereIn('source', ['chat', 'toko', 'whatsapp', 'manual', 'penawaran', 'langganan']);
        $n = 0;
        if ($cancel) {
            foreach ($open()->where('created_at', '<', now()->subHours($cancel))->with('items.product', 'contact', 'conversation')->limit(100)->get() as $o) {
                // Pembayaran bisa masuk tepat sebelum giliran ini.
                if ($o->fresh()->payment_status === 'unpaid') {
                    self::setStatus($o, 'cancelled');
                    $n++;
                }
            }
        }
        if ($remind && ! Quiet::active()) {
            foreach ($open()->whereNull('reminded_at')->whereNotNull('conversation_id')->whereBetween('created_at', [now()->subDays(3), now()->subHours($remind)])->with('contact', 'conversation')->limit(100)->get() as $o) {
                $o->update(['reminded_at' => now()]);
                self::notify($o, 'reminder');
                $n++;
            }
        }

        return $n;
    }

    public const NOTICES = [
        'reminder' => 'Halo {{nama_depan}}, pesanan {{pesanan.nomor}} sebesar {{pesanan.total}} masih menunggu pembayaran. Bayar di sini: {{pesanan.link}}',
        'paid' => 'Terima kasih {{nama_depan}}, pembayaran {{pesanan.nomor}} sebesar {{pesanan.total}} sudah kami terima.',
        'shipped' => 'Pesanan {{pesanan.nomor}} sudah dikirim lewat {{pesanan.kurir}} dengan resi {{pesanan.resi}}.',
        'completed' => 'Pesanan {{pesanan.nomor}} sudah selesai. Terima kasih sudah belanja di {{bisnis}}.',
        'cancelled' => 'Pesanan {{pesanan.nomor}} dibatalkan. Hubungi kami bila ada pertanyaan.',
    ];

    /** Kabari pelanggan di percakapan asalnya. */
    private static function notify(Order $o, string $event): void
    {
        $text = Tenant::setting('store.notice_'.$event, self::NOTICES[$event] ?? '');
        if ($text && $o->conversation && Tenant::setting('store.notify', true)) {
            Outbound::send($o->conversation, ['body' => Template::render($text, ['order' => $o, 'contact' => $o->contact])], ['sender_type' => 'bot']);
        }
    }
}
