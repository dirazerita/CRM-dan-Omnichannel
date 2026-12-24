<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class AiAgent extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['tools' => 'array', 'approval_tools' => 'array', 'is_active' => 'boolean'];

    public function runs()
    {
        return $this->hasMany(AiRun::class);
    }

    public function tests()
    {
        return $this->hasMany(AiTest::class);
    }
}
