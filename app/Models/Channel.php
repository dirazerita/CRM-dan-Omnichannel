<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Omni\ChannelTypes;
use App\Omni\Drivers\Driver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Channel extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $hidden = ['credentials'];

    protected $casts = [
        'credentials' => 'encrypted:array', 'settings' => 'array', 'state' => 'array', 'is_demo' => 'boolean', 'is_active' => 'boolean',
        'last_inbound_at' => 'datetime', 'last_checked_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $c) => $c->uuid ??= (string) Str::uuid());
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function flow()
    {
        return $this->belongsTo(Flow::class);
    }

    public function aiAgent()
    {
        return $this->belongsTo(AiAgent::class);
    }

    public function conversations()
    {
        return $this->hasMany(Conversation::class);
    }

    public function def(): array
    {
        return ChannelTypes::get($this->type);
    }

    public function driver(): Driver
    {
        return ChannelTypes::driver($this);
    }

    public function cred(string $key, mixed $default = null): mixed
    {
        $v = data_get($this->credentials, $key);

        return $v === null || $v === '' ? $default : $v;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key, $default);
    }

    public function putState(array $values): void
    {
        $this->update(['state' => array_merge($this->state ?? [], $values)]);
    }

    public function webhookUrl(): string
    {
        return url('/webhook/'.$this->type.'/'.$this->uuid);
    }
}
