<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class LifecycleStage extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['is_customer' => 'boolean'];

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }
}
