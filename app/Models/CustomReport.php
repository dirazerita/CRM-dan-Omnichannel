<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class CustomReport extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['config' => 'array', 'last_sent_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
