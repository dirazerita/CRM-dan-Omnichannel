<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Pipeline extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    public function deals()
    {
        return $this->hasMany(Deal::class);
    }

    public function stages()
    {
        return $this->hasMany(Stage::class)->orderBy('position');
    }
}
