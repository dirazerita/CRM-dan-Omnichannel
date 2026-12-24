<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class QaCriterion extends Model
{
    use BelongsToWorkspace;

    protected $table = 'qa_criteria';

    protected $guarded = [];
}
