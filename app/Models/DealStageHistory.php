<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DealStageHistory extends Model
{
    protected $table = 'deal_stage_history';

    protected $guarded = [];

    public function deal()
    {
        return $this->belongsTo(Deal::class);
    }

    public function from()
    {
        return $this->belongsTo(Stage::class, 'from_stage_id');
    }

    public function to()
    {
        return $this->belongsTo(Stage::class, 'to_stage_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
