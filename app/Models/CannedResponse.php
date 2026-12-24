<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class CannedResponse extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
