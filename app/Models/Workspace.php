<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Workspace extends Model
{
    protected $guarded = [];

    protected $casts = ['settings' => 'array', 'secrets' => 'encrypted:array', 'is_demo' => 'boolean', 'plan_until' => 'date'];

    protected $hidden = ['secrets'];

    public function users()
    {
        return $this->belongsToMany(User::class, 'workspace_user')->withPivot(['role_id', 'is_active', 'availability', 'max_chats', 'skills', 'last_assigned_at'])->withTimestamps();
    }

    public function activeUsers()
    {
        return $this->users()->wherePivot('is_active', true)->orderBy('name');
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key, $default);
    }

    public function putSettings(array $values): void
    {
        $settings = $this->settings ?? [];
        foreach ($values as $k => $v) {
            data_set($settings, $k, $v);
        }
        $this->update(['settings' => $settings]);
    }

    public function putSecrets(array $values): void
    {
        $secrets = $this->secrets ?? [];
        foreach ($values as $k => $v) {
            data_set($secrets, $k, $v);
        }
        $this->update(['secrets' => $secrets]);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? asset('storage/'.$this->logo_path) : null;
    }
}
