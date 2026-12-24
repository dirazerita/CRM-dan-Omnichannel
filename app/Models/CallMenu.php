<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class CallMenu extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['options' => 'array', 'is_active' => 'bool'];
}
