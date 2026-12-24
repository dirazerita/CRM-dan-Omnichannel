<?php

namespace App\Http\Controllers\PublicSite;

use App\Models\SitePage;
use App\Support\PageBlocks;

class PageController extends PublicController
{
    public function show(string $slug, string $page)
    {
        $w = $this->shop($slug);
        $p = SitePage::where('type', 'landing')->where('slug', $page)->firstOrFail();
        // Draf hanya bisa dilihat anggota bisnis ini.
        abort_unless($p->is_published || auth()->user()?->membership($w->id)?->is_active, 404);
        if ($p->is_published) {
            $p->timestamps = false;
            $p->increment('views');
        }

        return view('site.show', ['p' => $p, 'body' => PageBlocks::web($p->blocks, $p->theme ?? []), 'theme' => $p->theme ?? [], 'ws' => $w, 'edit' => false]);
    }
}
