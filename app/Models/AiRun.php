<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class AiRun extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['steps' => 'array'];

    public function agent()
    {
        return $this->belongsTo(AiAgent::class, 'ai_agent_id');
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }
}
