<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class ForumTopic extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['is_pinned' => 'boolean', 'last_at' => 'datetime'];

    public const STATUSES = ['pending' => 'Menunggu diperiksa', 'open' => 'Terbuka', 'closed' => 'Dikunci', 'hidden' => 'Disembunyikan'];

    public function posts()
    {
        return $this->hasMany(ForumPost::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function recount(): void
    {
        $q = $this->posts()->where('status', 'open');
        $this->update(['replies_count' => $q->count(), 'last_at' => $q->max('created_at') ?? $this->created_at]);
    }
}
