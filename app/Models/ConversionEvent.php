<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class ConversionEvent extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
}
