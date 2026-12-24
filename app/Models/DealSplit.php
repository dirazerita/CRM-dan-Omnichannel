<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class DealSplit extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['percent' => 'float'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
