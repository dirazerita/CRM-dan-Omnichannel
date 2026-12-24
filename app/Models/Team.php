<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Team extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    public function users()
    {
        return $this->belongsToMany(User::class);
    }
}
