<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class ApiToken extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['can_write' => 'boolean', 'last_used_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
