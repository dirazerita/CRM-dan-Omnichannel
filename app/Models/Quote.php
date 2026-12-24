<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Quote extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = [
        'valid_until' => 'date', 'sent_at' => 'datetime', 'viewed_at' => 'datetime', 'accepted_at' => 'datetime',
        'subtotal' => 'float', 'discount' => 'float', 'tax' => 'float', 'tax_rate' => 'float', 'total' => 'float',
    ];

    public const STATUSES = ['draft' => 'Draf', 'approval' => 'Menunggu persetujuan', 'approved' => 'Disetujui', 'sent' => 'Terkirim', 'viewed' => 'Dilihat', 'accepted' => 'Diterima', 'rejected' => 'Ditolak', 'expired' => 'Kedaluwarsa'];

    public function items()
    {
        return $this->hasMany(QuoteItem::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function deal()
    {
        return $this->belongsTo(Deal::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function url(): string
    {
        return route('public.quote', $this->token);
    }

    public function recalculate(): void
    {
        $sub = $this->items()->get()->sum(fn ($i) => $i->qty * $i->price * (1 - $i->discount / 100));
        $base = max(0, $sub - $this->discount);
        $tax = round($base * $this->tax_rate / 100, 2);
        $this->update(['subtotal' => $sub, 'tax' => $tax, 'total' => $base + $tax]);
    }
}
