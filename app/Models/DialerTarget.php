<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class DialerTarget extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['next_at' => 'datetime'];

    public const STATUSES = ['wait' => 'Menunggu', 'calling' => 'Ditelepon', 'done' => 'Selesai', 'missed' => 'Tidak diangkat', 'stop' => 'Tidak mau ditelepon'];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function dialer()
    {
        return $this->belongsTo(Dialer::class);
    }

    public function call()
    {
        return $this->belongsTo(Call::class);
    }
}
