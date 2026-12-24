<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class WebhookLog extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }
}
