<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Paket untuk ruang kerja lain di pemasangan ini. Diatur operator, bukan milik satu ruang kerja. */
class Plan extends Model
{
    protected $guarded = [];

    protected $casts = ['limits' => 'array', 'price' => 'float', 'is_active' => 'boolean'];
}
