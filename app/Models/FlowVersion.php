<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FlowVersion extends Model
{
    protected $guarded = [];

    protected $casts = ['graph' => 'array'];

    public function flow()
    {
        return $this->belongsTo(Flow::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
