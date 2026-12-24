<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** Pasangan produk di sini dengan barang di marketplace. */
class ProductLink extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['price' => 'float', 'meta' => 'array', 'pushed_at' => 'datetime'];

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class);
    }
}
