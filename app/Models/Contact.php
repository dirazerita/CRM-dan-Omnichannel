<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasTags;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Contact extends Model
{
    use BelongsToWorkspace, HasTags;

    protected $guarded = [];

    protected $casts = [
        'custom' => 'array', 'referral' => 'array', 'birthday' => 'date', 'opted_out_at' => 'datetime', 'blocked_at' => 'datetime',
        'last_contacted_at' => 'datetime', 'last_inbound_at' => 'datetime', 'last_order_at' => 'datetime', 'orders_total' => 'float',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $c) {
            if ($c->isDirty('phone')) {
                $c->phone = Phone::normalize($c->phone);
            }
            if ($c->isDirty('email') && $c->email) {
                $c->email = mb_strtolower(trim($c->email));
            }
        });
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function stage()
    {
        return $this->belongsTo(LifecycleStage::class, 'lifecycle_stage_id');
    }

    public function tier()
    {
        return $this->belongsTo(LoyaltyTier::class, 'loyalty_tier_id');
    }

    public function identities()
    {
        return $this->hasMany(ContactIdentity::class);
    }

    public function conversations()
    {
        return $this->hasMany(Conversation::class);
    }

    public function deals()
    {
        return $this->hasMany(Deal::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function timeline()
    {
        return $this->hasMany(Timeline::class);
    }

    public function notes()
    {
        return $this->morphMany(Note::class, 'notable');
    }

    public function files()
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function firstName(): string
    {
        return preg_split('/\s+/', trim($this->name))[0] ?? $this->name;
    }

    public function initials(): string
    {
        return User::initialsOf($this->name);
    }

    public function canReceiveMarketing(): bool
    {
        return ! $this->opted_out_at && ! $this->blocked_at;
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }
        $digits = ltrim(preg_replace('/\D/', '', $term), '0');

        return $q->where(function ($w) use ($term, $digits) {
            $w->where('contacts.name', 'like', "%{$term}%")->orWhere('contacts.email', 'like', "%{$term}%");
            if (strlen($digits) >= 3) {
                $w->orWhere('contacts.phone', 'like', "%{$digits}%");
            }
        });
    }

    /** Nomor telepon yang disamarkan bila pengguna tidak punya izin melihatnya. */
    public function shownPhone(): ?string
    {
        return Phone::shown($this->phone);
    }

    public function shownEmail(): ?string
    {
        if (! $this->email || ! auth()->check() || auth()->user()->hasPermission('contacts.reveal')) {
            return $this->email;
        }
        [$a, $b] = array_pad(explode('@', $this->email, 2), 2, '');

        return mb_substr($a, 0, 2).'•••@'.$b;
    }
}
