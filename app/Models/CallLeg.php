<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class CallLeg extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['joined_at' => 'datetime', 'left_at' => 'datetime'];

    protected static function booted(): void
    {
        // Dering di aplikasi HP dihentikan begitu telepon ini diangkat orang lain, dibatalkan, atau lewat waktu.
        static::updated(function (self $l) {
            if ($l->via === 'app' && $l->wasChanged('status') && $l->getRawOriginal('status') !== 'joined' && ! in_array($l->status, ['ringing', 'joined'], true) && ! $l->joined_at) {
                \App\Services\AppPush::send([$l->user_id], ['kind' => 'telepon-selesai', 'leg' => $l->id, 'body' => $l->call?->name()]);
            }
        });
    }

    public function call()
    {
        return $this->belongsTo(Call::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
