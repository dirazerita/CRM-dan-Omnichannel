<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['price' => 'float', 'compare_price' => 'float', 'cost' => 'float', 'is_active' => 'boolean'];

    public function imageUrl(): ?string
    {
        return $this->image_path ? asset('storage/'.$this->image_path) : null;
    }

    public function variants()
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position')->orderBy('id');
    }

    public function inStock(float $qty = 1): bool
    {
        return $this->stock === null || $this->stock >= $qty;
    }
}
