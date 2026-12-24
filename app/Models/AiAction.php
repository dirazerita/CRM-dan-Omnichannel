<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class AiAction extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['args' => 'array'];

    public function agent()
    {
        return $this->belongsTo(AiAgent::class, 'ai_agent_id');
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function run()
    {
        return $this->belongsTo(AiRun::class, 'ai_run_id');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
