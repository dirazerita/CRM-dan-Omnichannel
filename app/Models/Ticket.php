<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasTags;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    use BelongsToWorkspace, HasTags;

    protected $guarded = [];

    protected $casts = [
        'custom' => 'array', 'sla_breached' => 'boolean', 'first_due_at' => 'datetime', 'first_response_at' => 'datetime',
        'resolve_due_at' => 'datetime', 'resolved_at' => 'datetime',
    ];

    public const STATUSES = ['open' => 'Baru', 'progress' => 'Dikerjakan', 'waiting' => 'Menunggu pelanggan', 'resolved' => 'Selesai', 'closed' => 'Ditutup'];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function comments()
    {
        return $this->hasMany(TicketComment::class);
    }

    public function slaPolicy()
    {
        return $this->belongsTo(SlaPolicy::class);
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, ['resolved', 'closed'], true);
    }
}
