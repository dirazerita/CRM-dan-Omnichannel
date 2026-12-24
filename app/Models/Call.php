<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Call extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['path' => 'array', 'transcript' => 'array', 'queued_at' => 'datetime', 'answered_at' => 'datetime', 'ended_at' => 'datetime', 'on_hold' => 'bool', 'is_simulated' => 'bool'];

    protected $hidden = ['offer', 'answer'];

    /** Status selama telepon masih berjalan. */
    public const LIVE = ['menu', 'ai', 'queued', 'ringing', 'active', 'voicemail'];

    public const STATUSES = ['menu' => 'Di menu suara', 'ai' => 'Bicara dengan AI', 'queued' => 'Menunggu di antrean', 'ringing' => 'Berdering', 'active' => 'Berbicara', 'voicemail' => 'Merekam pesan', 'completed' => 'Selesai', 'no-answer' => 'Tidak terjawab', 'failed' => 'Gagal'];

    protected static function booted(): void
    {
        static::creating(fn (Call $c) => $c->uuid ??= (string) Str::uuid());
    }

    public function isLive(): bool
    {
        return in_array($this->status, self::LIVE, true);
    }

    public function legs()
    {
        return $this->hasMany(CallLeg::class);
    }

    public function queue()
    {
        return $this->belongsTo(CallQueue::class);
    }

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    public function name(): string
    {
        return $this->contact?->name ?: (Phone::shown($this->phone) ?: 'Nomor tidak dikenal');
    }

    /** Catat langkah penelepon: menu, tombol, antrean, dan seterusnya. */
    public function step(string $text): void
    {
        $this->path = [...($this->path ?? []), ['at' => now()->toIso8601String(), 'text' => $text]];
        $this->save();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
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
}
