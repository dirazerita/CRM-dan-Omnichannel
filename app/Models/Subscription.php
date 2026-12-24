<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** Langganan: menerbitkan pesanan dan tagihan berkala. Kartu hanya didebit bila pelanggan menyetujuinya, lihat App\Services\AutoCharge. */
class Subscription extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['items' => 'array', 'amount' => 'float', 'starts_on' => 'date', 'next_on' => 'date', 'ends_on' => 'date', 'auto_charge' => 'boolean', 'card_token' => 'encrypted', 'card_expires_on' => 'date', 'card_limit' => 'float', 'card_agreed_at' => 'datetime', 'charge_at' => 'datetime', 'reminded_for' => 'date'];

    protected $hidden = ['card_token'];

    public const UNITS = ['week' => 'minggu', 'month' => 'bulan', 'year' => 'tahun'];

    public const STATUSES = ['active' => 'Aktif', 'paused' => 'Dijeda', 'ended' => 'Berakhir'];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function rhythm(): string
    {
        return 'Setiap '.($this->every > 1 ? $this->every.' ' : '').self::UNITS[$this->unit];
    }

    /** Nilai per bulan, untuk pendapatan berulang. */
    public function monthly(): float
    {
        return $this->amount / $this->every * ['week' => 52 / 12, 'month' => 1, 'year' => 1 / 12][$this->unit];
    }
}
