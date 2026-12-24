<?php

namespace App\Models\Concerns;

use App\Models\Workspace;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope('workspace', function (Builder $q) {
            if (Tenant::id()) {
                $q->where($q->getModel()->getTable().'.workspace_id', Tenant::id());
            } elseif (! Tenant::bypassed()) {
                $q->whereRaw('1 = 0');
            }
        });
        static::creating(function ($m) {
            $m->workspace_id ??= Tenant::id();
        });
    }

    public function workspace()
    {
        return $this->belongsTo(Workspace::class);
    }
}
