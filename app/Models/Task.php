<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['due_at' => 'datetime', 'done_at' => 'datetime', 'reminded_at' => 'datetime'];

    public const TYPES = ['todo' => 'Tugas', 'call' => 'Telepon', 'meeting' => 'Rapat', 'wa' => 'Kirim WA', 'email' => 'Kirim email', 'visit' => 'Kunjungan'];

    public const ICONS = ['todo' => 'square-check', 'call' => 'phone', 'meeting' => 'users', 'wa' => 'message-circle', 'email' => 'mail', 'visit' => 'map-pin'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function deal()
    {
        return $this->belongsTo(Deal::class);
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function isOverdue(): bool
    {
        return ! $this->done_at && $this->due_at?->isPast();
    }
}
