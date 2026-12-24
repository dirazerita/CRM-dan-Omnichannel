<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class FormSubmission extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['data' => 'array'];

    public function form()
    {
        return $this->belongsTo(LeadForm::class, 'lead_form_id');
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
}
