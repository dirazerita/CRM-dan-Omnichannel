<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class SequenceEnrollment extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['next_at' => 'datetime'];

    public function sequence()
    {
        return $this->belongsTo(Sequence::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
}
