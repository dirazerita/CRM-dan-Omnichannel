<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class CustomField extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['is_required' => 'boolean'];
}
