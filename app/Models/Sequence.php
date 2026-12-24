<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Sequence extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['steps' => 'array', 'stop_on_reply' => 'boolean', 'is_active' => 'boolean'];

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    public function enrollments()
    {
        return $this->hasMany(SequenceEnrollment::class);
    }
}
