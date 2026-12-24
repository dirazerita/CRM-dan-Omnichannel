<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class PendingAction extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['payload' => 'array', 'run_at' => 'datetime'];
}
