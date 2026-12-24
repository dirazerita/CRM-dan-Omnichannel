<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** Variasi produk, misalnya ukuran M warna merah, dengan harga dan stok sendiri. */
class ProductVariant extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['price' => 'float', 'is_active' => 'boolean'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function inStock(float $qty = 1): bool
    {
        return $this->stock === null || $this->stock >= $qty;
    }
}
