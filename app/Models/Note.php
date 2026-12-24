<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Note extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['is_pinned' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function notable()
    {
        return $this->morphTo();
    }
}
