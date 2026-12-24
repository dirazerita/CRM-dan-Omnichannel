<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['staff_ids' => 'array', 'is_active' => 'boolean'];

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }
}
