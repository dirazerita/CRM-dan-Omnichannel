<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Flow extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['draft' => 'array', 'graph' => 'array', 'is_active' => 'boolean'];

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    public function versions()
    {
        return $this->hasMany(FlowVersion::class);
    }

    public function stats()
    {
        return $this->hasMany(FlowNodeStat::class);
    }
}
