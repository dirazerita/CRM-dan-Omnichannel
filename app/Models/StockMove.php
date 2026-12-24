<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** Catatan setiap perubahan stok. */
class StockMove extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    public const REASONS = ['sale' => 'Terjual', 'cancel' => 'Pesanan batal', 'adjust' => 'Penyesuaian', 'in' => 'Barang masuk', 'transfer' => 'Pindah gudang', 'marketplace' => 'Terjual di marketplace'];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
