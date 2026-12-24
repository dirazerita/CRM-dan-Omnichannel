<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class SlaPolicy extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['business_hours_only' => 'boolean'];

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    public function escalatee()
    {
        return $this->belongsTo(User::class, 'escalate_to');
    }
}
