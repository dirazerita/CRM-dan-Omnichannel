<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class AutomationLog extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    public function rule()
    {
        return $this->belongsTo(AutomationRule::class, 'automation_rule_id');
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
}
