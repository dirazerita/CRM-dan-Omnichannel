<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class KbCategory extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    public function articles()
    {
        return $this->hasMany(KbArticle::class);
    }
}
