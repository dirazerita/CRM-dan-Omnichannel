<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** Landing page atau desain email, disusun dari blok. */
class SitePage extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['blocks' => 'array', 'theme' => 'array', 'is_published' => 'boolean'];

    public function url(): string
    {
        return route('public.page', [Workspace::find($this->workspace_id)->slug, $this->slug]);
    }
}
