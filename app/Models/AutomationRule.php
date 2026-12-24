<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class AutomationRule extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['conditions' => 'array', 'actions' => 'array', 'is_active' => 'boolean', 'once_per_contact' => 'boolean', 'last_run_at' => 'datetime'];

    public function logs()
    {
        return $this->hasMany(AutomationLog::class);
    }
}
