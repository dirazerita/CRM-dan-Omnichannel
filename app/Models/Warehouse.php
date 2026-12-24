<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['is_main' => 'boolean', 'is_active' => 'boolean'];

    public function levels()
    {
        return $this->hasMany(StockLevel::class);
    }
}
