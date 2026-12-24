<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Visit extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['planned_at' => 'datetime', 'checked_in_at' => 'datetime', 'checked_out_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
}
