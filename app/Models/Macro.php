<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Macro extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['actions' => 'array'];
}
