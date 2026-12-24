<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** Halaman, artikel blog, atau desain email, disusun dari blok. */
class SitePage extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['blocks' => 'array', 'theme' => 'array', 'is_published' => 'boolean', 'in_index' => 'boolean', 'published_at' => 'datetime'];

    public function url(): string
    {
        $w = Workspace::find($this->workspace_id);

        return $this->type === 'post' ? \App\Support\Site::url($w, 'blog/'.$this->slug, true) : ($w->setting('site.on') ? \App\Support\Site::url($w, (string) $this->slug, true) : route('public.page', [$w->slug, $this->slug]));
    }

    /** Ringkasan untuk daftar artikel: keterangan yang ditulis, atau awal teksnya. */
    public function excerpt(int $n = 160): string
    {
        $t = $this->description ?: collect($this->blocks)->map(fn ($b) => $b['data']['body'] ?? $b['data']['text'] ?? null)->filter()->first();

        return \Illuminate\Support\Str::limit(trim(strip_tags(\App\Support\PageBlocks::md((string) $t))), $n);
    }

    public function coverUrl(): ?string
    {
        $c = $this->cover ?: collect($this->blocks)->pluck('data.image')->filter()->first();

        return $c ? asset('storage/'.$c) : null;
    }
}
