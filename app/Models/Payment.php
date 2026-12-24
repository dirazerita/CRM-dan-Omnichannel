<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['amount' => 'float', 'proof_check' => 'array', 'paid_at' => 'datetime', 'expires_at' => 'datetime', 'is_simulated' => 'boolean'];

    public const PROVIDERS = ['manual' => 'Transfer manual', 'midtrans' => 'Midtrans', 'xendit' => 'Xendit', 'demo' => 'Demo'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }
}
