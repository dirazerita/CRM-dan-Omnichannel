<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

class Audit
{
    private const HIDDEN = ['password', 'credentials', 'secrets', 'token_hash', 'two_factor_secret', 'secret', 'remember_token'];

    public static function log(string $action, ?Model $subject = null, ?string $description = null, ?array $changes = null): void
    {
        if ($changes === null && $subject?->wasChanged()) {
            $changes = collect($subject->getChanges())->except(['updated_at', ...self::HIDDEN])->all();
        }
        if ($changes) {
            $changes = collect($changes)->map(fn ($v, $k) => in_array($k, self::HIDDEN, true) ? '(disembunyikan)' : $v)->all();
        }
        AuditLog::create([
            'workspace_id' => Tenant::id(),
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'description' => $description ? mb_substr($description, 0, 250) : null,
            'changes' => $changes ?: null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
