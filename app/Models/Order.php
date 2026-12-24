<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = [
        'subtotal' => 'float', 'discount' => 'float', 'shipping_cost' => 'float', 'tax' => 'float', 'total' => 'float',
        'paid_at' => 'datetime', 'reminded_at' => 'datetime', 'shipped_at' => 'datetime', 'completed_at' => 'datetime',
    ];

    public const STATUSES = ['new' => 'Baru', 'processing' => 'Diproses', 'shipped' => 'Dikirim', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'];

    public const PAYMENT = ['unpaid' => 'Belum dibayar', 'review' => 'Cek bukti', 'paid' => 'Lunas', 'refunded' => 'Dikembalikan'];

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function deal()
    {
        return $this->belongsTo(Deal::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function url(): string
    {
        return route('public.invoice', $this->token);
    }
}
