<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\StockMove;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu pintu untuk semua perubahan stok. Angka di produk dan variasi selalu jumlah semua gudang.
 * Bisnis tanpa gudang tetap memakai satu angka saja. Stok kosong (null) berarti tidak dihitung.
 */
class Stock
{
    /** @return Collection<int, Warehouse> */
    public static function warehouses(): Collection
    {
        return Warehouse::where('is_active', true)->orderByDesc('is_main')->orderBy('id')->get();
    }

    public static function move(Product $p, ?ProductVariant $v, int $qty, string $reason, ?int $warehouseId = null, ?Order $o = null, ?string $note = null): void
    {
        $holder = $v ?? $p;
        if ($qty === 0 || $holder->stock === null) {
            return;
        }
        $warehouseId ??= self::warehouses()->first()?->id;
        if ($warehouseId) {
            $l = StockLevel::firstOrCreate(['warehouse_id' => $warehouseId, 'product_id' => $p->id, 'variant_id' => $v->id ?? 0]);
            $l->increment('qty', $qty);
        }
        $holder->increment('stock', $qty);
        StockMove::create(['warehouse_id' => $warehouseId, 'product_id' => $p->id, 'variant_id' => $v?->id, 'order_id' => $o?->id, 'user_id' => auth()->id(), 'qty' => $qty, 'reason' => $reason, 'note' => $note]);
        if ($v) {
            self::total($p);
        }
    }

    /** Stok produk bervariasi adalah jumlah stok variasinya. */
    public static function total(Product $p): void
    {
        $all = $p->variants()->where('is_active', true)->pluck('stock');
        if ($all->isNotEmpty()) {
            Product::whereKey($p->id)->update(['stock' => $all->containsStrict(null) ? null : $all->sum()]);
            $p->refresh();
        }
    }

    /** Ubah stok menjadi angka tertentu; selisihnya dicatat sebagai penyesuaian. */
    public static function set(Product $p, ?ProductVariant $v, ?int $target, ?int $warehouseId = null, string $note = 'Diubah di data produk'): void
    {
        $holder = $v ?? $p;
        if ($target === null || $holder->stock === null) {
            $before = $holder->stock;
            $holder->update(['stock' => $target === null ? null : 0]);
            if ($target === null) {
                StockLevel::where('product_id', $p->id)->where('variant_id', $v->id ?? 0)->delete();
            }
            if ($before === null && $target) {
                self::move($p, $v, $target, 'adjust', $warehouseId, null, $note);
            } elseif ($v) {
                self::total($p);
            }

            return;
        }
        $now = $warehouseId ? (int) StockLevel::where(['warehouse_id' => $warehouseId, 'product_id' => $p->id, 'variant_id' => $v->id ?? 0])->value('qty') : $holder->stock;
        self::move($p, $v, $target - $now, 'adjust', $warehouseId, null, $note);
    }

    /** Gudang pertama menampung semua stok yang sudah ada. */
    public static function adopt(Warehouse $w): void
    {
        DB::transaction(function () use ($w) {
            foreach (Product::with('variants')->whereNotNull('stock')->get() as $p) {
                foreach ($p->variants->isEmpty() ? [null] : $p->variants as $v) {
                    StockLevel::firstOrCreate(['warehouse_id' => $w->id, 'product_id' => $p->id, 'variant_id' => $v->id ?? 0], ['qty' => (int) ($v ?? $p)->stock]);
                }
            }
        });
    }

    /**
     * Pilih gudang pengirim: yang stoknya cukup untuk semua barang, dahulukan yang sekota, lalu gudang utama.
     *
     * @param  list<array{product:?Product,variant:?ProductVariant,qty:float}>  $rows
     */
    public static function pick(array $rows, ?string $city): ?Warehouse
    {
        $all = self::warehouses();
        if ($all->isEmpty()) {
            return null;
        }
        $levels = StockLevel::whereIn('product_id', collect($rows)->pluck('product.id')->filter())->get()->groupBy('warehouse_id');
        $near = fn (Warehouse $w) => $city && $w->city && (str_contains(mb_strtolower($city), mb_strtolower($w->city)) || str_contains(mb_strtolower($w->city), mb_strtolower($city)));
        $enough = $all->filter(fn ($w) => collect($rows)->every(function ($r) use ($levels, $w) {
            $h = $r['variant'] ?? $r['product'];

            return ! $h || $h->stock === null || (int) ($levels[$w->id] ?? collect())->where('product_id', $r['product']->id)->firstWhere('variant_id', $r['variant']->id ?? 0)?->qty >= $r['qty'];
        }));

        return $enough->first($near) ?? $enough->first() ?? $all->first();
    }

    /** Kurangi stok untuk pesanan. Bila gudang pilihan kurang, sisanya diambil dari gudang lain. */
    public static function sell(Order $o, string $reason = 'sale'): void
    {
        foreach ($o->items()->with('product', 'variant')->get() as $i) {
            $left = (int) $i->qty;
            if (! $i->product || ($i->variant ?? $i->product)->stock === null || $left <= 0) {
                continue;
            }
            $levels = StockLevel::where('product_id', $i->product_id)->where('variant_id', $i->variant_id ?? 0)->where('qty', '>', 0)->get()->sortByDesc(fn ($l) => $l->warehouse_id === $o->warehouse_id ? PHP_INT_MAX : $l->qty);
            foreach ($levels as $l) {
                $take = min($left, $l->qty);
                self::move($i->product, $i->variant, -$take, $reason, $l->warehouse_id, $o);
                if (($left -= $take) <= 0) {
                    break;
                }
            }
            if ($left > 0) {
                self::move($i->product, $i->variant, -$left, $reason, $o->warehouse_id, $o);
            }
        }
    }

    /** Kembalikan stok pesanan yang batal ke gudang asalnya, sekali saja. */
    public static function restore(Order $o): void
    {
        $net = StockMove::where('order_id', $o->id)->with('product', 'variant')->get()->groupBy(fn ($m) => $m->warehouse_id.':'.$m->product_id.':'.$m->variant_id);
        foreach ($net as $g) {
            $m = $g->first();
            if ($m->product && ($n = -$g->sum('qty')) > 0) {
                self::move($m->product, $m->variant, $n, 'cancel', $m->warehouse_id, $o);
            }
        }
    }

    public static function transfer(Product $p, ?ProductVariant $v, int $from, int $to, int $qty): void
    {
        DB::transaction(function () use ($p, $v, $from, $to, $qty) {
            $have = (int) StockLevel::where(['warehouse_id' => $from, 'product_id' => $p->id, 'variant_id' => $v->id ?? 0])->lockForUpdate()->value('qty');
            abort_if($qty > $have, 422, 'Stok di gudang asal hanya '.$have.'.');
            self::move($p, $v, -$qty, 'transfer', $from);
            self::move($p, $v, $qty, 'transfer', $to);
        });
    }
}
