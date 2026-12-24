<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class LoyaltyTier extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }
}
