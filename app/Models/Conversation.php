<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasTags;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Conversation extends Model
{
    use BelongsToWorkspace, HasTags;

    protected $guarded = [];

    protected $casts = [
        'bot_active' => 'boolean', 'bot_state' => 'array', 'referral' => 'array', 'custom' => 'array', 'sla_breached' => 'boolean', 'resolved_by_ai' => 'boolean',
        'last_message_at' => 'datetime', 'last_inbound_at' => 'datetime', 'waiting_since' => 'datetime', 'window_expires_at' => 'datetime',
        'snoozed_until' => 'datetime', 'first_response_at' => 'datetime', 'resolved_at' => 'datetime', 'sla_due_at' => 'datetime',
    ];

    public const STATUSES = ['open' => 'Terbuka', 'snoozed' => 'Ditunda', 'resolved' => 'Selesai'];

    public const PRIORITIES = ['low' => 'Rendah', 'normal' => 'Normal', 'high' => 'Tinggi', 'urgent' => 'Mendesak'];

    public const KINDS = ['dm' => 'Chat', 'comment' => 'Komentar', 'email' => 'Email', 'review' => 'Ulasan', 'group' => 'Grup'];

    protected static function booted(): void
    {
        static::creating(fn (self $c) => $c->uuid ??= (string) Str::uuid());
    }

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function identity()
    {
        return $this->belongsTo(ContactIdentity::class, 'contact_identity_id');
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function participants()
    {
        return $this->belongsToMany(User::class, 'conversation_participants');
    }

    public function slaPolicy()
    {
        return $this->belongsTo(SlaPolicy::class);
    }

    public function qaReviews()
    {
        return $this->hasMany(QaReview::class);
    }

    /** Batasi ke percakapan yang boleh dilihat pengguna. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if ($user->hasPermission('inbox.all')) {
            return $q;
        }
        $teams = $user->teams()->where('workspace_id', \App\Support\Tenant::id())->pluck('teams.id');

        return $q->where(fn ($w) => $w->where('assignee_id', $user->id)
            ->orWhereHas('participants', fn ($p) => $p->where('users.id', $user->id))
            ->orWhere(fn ($u) => $u->whereNull('assignee_id')->where(fn ($t) => $t->whereNull('team_id')->orWhereIn('team_id', $teams))));
    }

    /** Apakah pesan bebas masih boleh dikirim menurut aturan kanal. */
    public function windowOpen(): bool
    {
        return ! $this->window_expires_at || $this->window_expires_at->isFuture();
    }
}
