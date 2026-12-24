<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class WidgetVisitor extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['pages' => 'array', 'typing_at' => 'datetime', 'last_seen_at' => 'datetime'];

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }
}
