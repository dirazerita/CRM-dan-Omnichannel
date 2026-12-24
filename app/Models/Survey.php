<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Survey extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    public function responses()
    {
        return $this->hasMany(SurveyResponse::class);
    }
}
