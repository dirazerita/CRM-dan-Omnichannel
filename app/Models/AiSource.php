<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class AiSource extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];
}
