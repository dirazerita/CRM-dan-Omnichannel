<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasTags;
use Illuminate\Database\Eloquent\Model;

class Deal extends Model
{
    use BelongsToWorkspace, HasTags;

    protected $guarded = [];

    protected $casts = [
        'custom' => 'array', 'expected_close_at' => 'date', 'stage_entered_at' => 'datetime', 'closed_at' => 'datetime',
        'value' => 'float', 'is_repeat' => 'boolean',
    ];

    public function pipeline()
    {
        return $this->belongsTo(Pipeline::class);
    }

    public function stage()
    {
        return $this->belongsTo(Stage::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function items()
    {
        return $this->hasMany(DealItem::class);
    }

    public function splits()
    {
        return $this->hasMany(DealSplit::class);
    }

    public function history()
    {
        return $this->hasMany(DealStageHistory::class);
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function quotes()
    {
        return $this->hasMany(Quote::class);
    }

    public function notes()
    {
        return $this->morphMany(Note::class, 'notable');
    }

    public function files()
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function timeline()
    {
        return $this->hasMany(Timeline::class);
    }

    public function daysInStage(): int
    {
        return $this->stage_entered_at ? (int) $this->stage_entered_at->diffInDays(now()) : 0;
    }

    /** Deal terlalu lama diam di satu tahap. */
    public function isRotting(): bool
    {
        return $this->status === 'open' && $this->stage?->rot_days > 0 && $this->daysInStage() >= $this->stage->rot_days;
    }

    public function weightedValue(): float
    {
        return match ($this->status) {
            'won' => (float) $this->value,
            'lost' => 0,
            default => $this->value * ($this->stage?->probability ?? 0) / 100,
        };
    }
}
