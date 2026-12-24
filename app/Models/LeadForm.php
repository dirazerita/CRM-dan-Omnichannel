<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class LeadForm extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['fields' => 'array', 'settings' => 'array', 'is_active' => 'boolean'];

    public function submissions()
    {
        return $this->hasMany(FormSubmission::class);
    }
}
