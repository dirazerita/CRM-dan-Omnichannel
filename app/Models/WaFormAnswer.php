<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class WaFormAnswer extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['data' => 'array'];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
}
