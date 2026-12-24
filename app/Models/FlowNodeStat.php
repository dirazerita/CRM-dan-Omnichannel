<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FlowNodeStat extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function flow()
    {
        return $this->belongsTo(Flow::class);
    }
}
