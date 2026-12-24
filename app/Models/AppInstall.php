<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class AppInstall extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['settings' => 'array', 'secrets' => 'encrypted:array', 'events' => 'array', 'state' => 'array', 'is_active' => 'boolean', 'last_run_at' => 'datetime'];

    protected $hidden = ['secrets'];

    public function value(string $k): ?string
    {
        return $this->secrets[$k] ?? $this->settings[$k] ?? null;
    }
}
