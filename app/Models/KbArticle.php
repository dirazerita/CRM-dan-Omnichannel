<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class KbArticle extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['is_internal' => 'boolean', 'use_for_ai' => 'boolean'];

    public function category()
    {
        return $this->belongsTo(KbCategory::class, 'kb_category_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
