<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class ScoreRule extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];
}
