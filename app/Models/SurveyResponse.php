<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class SurveyResponse extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['answered_at' => 'datetime'];

    public function survey()
    {
        return $this->belongsTo(Survey::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
