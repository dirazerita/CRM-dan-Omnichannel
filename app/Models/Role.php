<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['permissions' => 'array', 'is_system' => 'boolean'];
}
