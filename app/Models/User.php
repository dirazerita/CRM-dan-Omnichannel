<?php

namespace App\Models;

use App\Support\Permissions;
use App\Support\Tenant;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret'];

    protected $casts = [
        'email_verified_at' => 'datetime', 'password' => 'hashed', 'two_factor_secret' => 'encrypted',
        'two_factor_enabled_at' => 'datetime', 'preferences' => 'array', 'is_operator' => 'boolean', 'last_seen_at' => 'datetime',
    ];

    private array $membershipCache = [];

    public function workspaces()
    {
        return $this->belongsToMany(Workspace::class, 'workspace_user')->withPivot(['role_id', 'is_active', 'availability', 'max_chats', 'skills', 'last_assigned_at'])->withTimestamps();
    }

    public function teams()
    {
        return $this->belongsToMany(Team::class);
    }

    /** Keanggotaan di ruang kerja aktif: peran + izin. */
    public function membership(?int $workspaceId = null): ?object
    {
        $id = $workspaceId ?? Tenant::id();
        if (! $id) {
            return null;
        }

        return $this->membershipCache[$id] ??= \DB::table('workspace_user')
            ->leftJoin('roles', 'roles.id', '=', 'workspace_user.role_id')
            ->where('workspace_user.workspace_id', $id)->where('workspace_user.user_id', $this->id)
            ->first(['workspace_user.*', 'roles.key as role_key', 'roles.name as role_name', 'roles.permissions']);
    }

    public function forgetMembership(): void
    {
        $this->membershipCache = [];
    }

    public function hasPermission(string $permission): bool
    {
        $m = $this->membership();
        if (! $m || ! $m->is_active) {
            return false;
        }
        if ($m->role_key === 'owner') {
            return true;
        }
        $granted = json_decode($m->permissions ?? '[]', true) ?: [];

        return in_array($permission, $granted, true) && array_key_exists($permission, Permissions::flat());
    }

    public function roleKey(): ?string
    {
        return $this->membership()?->role_key;
    }

    public function initials(): string
    {
        return self::initialsOf($this->name);
    }

    public static function initialsOf(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];

        return mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? asset('storage/'.$this->avatar_path) : null;
    }
}
