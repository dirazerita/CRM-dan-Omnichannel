<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class ContactIdentity extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['meta' => 'array'];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }
}
