<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class AiTest extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['expect_handoff' => 'boolean', 'passed' => 'boolean', 'ran_at' => 'datetime'];

    public function agent()
    {
        return $this->belongsTo(AiAgent::class, 'ai_agent_id');
    }
}
