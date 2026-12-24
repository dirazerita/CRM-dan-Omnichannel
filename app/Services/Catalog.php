<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;

/** Mencari produk dan variasinya dari SKU, kunci "produk-variasi", atau nama. */
class Catalog
{
    /** @return array{0:?Product,1:?ProductVariant} */
    public static function bySku(?string $sku): array
    {
        if (blank($sku)) {
            return [null, null];
        }
        $v = ProductVariant::where('sku', $sku)->where('is_active', true)->first();

        return $v ? [$v->product, $v] : [Product::where('sku', $sku)->first(), null];
    }

    /** @return array{0:?Product,1:?ProductVariant} */
    public static function byKey(string|int|null $key): array
    {
        [$p, $v] = array_pad(explode('-', (string) $key, 2), 2, 0);
        $p = Product::where('is_active', true)->with('variants')->find((int) $p);

        return [$p, $p && (int) $v ? $p->variants->where('is_active', true)->firstWhere('id', (int) $v) : null];
    }

    /** Daftar datar: produk bervariasi muncul per variasi. */
    public static function flat(int $limit = 500): Collection
    {
        return Product::where('is_active', true)->with('variants')->orderBy('name')->limit($limit)->get()->flatMap(fn ($p) => ($a = $p->variants->where('is_active', true))->isEmpty()
            ? [['id' => (string) $p->id, 'name' => $p->name, 'price' => $p->price, 'stock' => $p->stock]]
            : $a->map(fn ($v) => ['id' => $p->id.'-'.$v->id, 'name' => $p->name.' - '.$v->name, 'price' => $v->price, 'stock' => $v->stock]))->values();
    }
}
