<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class CallLeg extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['joined_at' => 'datetime', 'left_at' => 'datetime'];

    public function call()
    {
        return $this->belongsTo(Call::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
