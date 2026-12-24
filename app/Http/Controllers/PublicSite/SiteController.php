<?php

namespace App\Http\Controllers\PublicSite;

use App\Models\SitePage;
use App\Models\Workspace;
use App\Support\PageBlocks;
use App\Support\Site;

/** Situs bisnis untuk umum. */
class SiteController extends PublicController
{
    private function isMember(Workspace $w): bool
    {
        return (bool) auth()->user()?->membership($w->id)?->is_active;
    }

    private function render(Workspace $w, SitePage $p, string $path)
    {
        abort_unless(($p->is_published && (! $p->published_at || $p->published_at->isPast())) || $this->isMember($w), 404);
        if ($p->is_published) {
            $p->timestamps = false;
            $p->increment('views');
        }

        return view('site.show', ['p' => $p, 'body' => PageBlocks::web($p->blocks, $p->theme ?? []), 'theme' => $p->theme ?? [], 'ws' => $w, 'edit' => false, 'site' => true, 'canonical' => Site::url($w, $path, true), 'more' => $p->type === 'post' ? Site::posts(4, $p->category)->where('id', '!=', $p->id)->take(3) : collect()]);
    }

    public function home(string $slug)
    {
        $w = $this->openSite($slug);
        $p = SitePage::where('type', 'landing')->find((int) $w->setting('site.home')) ?? SitePage::where('type', 'landing')->where('is_published', true)->oldest('id')->first();
        abort_unless($p, 404);

        return $this->render($w, $p, '');
    }

    public function page(string $slug, string $page)
    {
        $w = $this->openSite($slug);

        return $this->render($w, SitePage::where('type', 'landing')->where('slug', $page)->firstOrFail(), $page);
    }

    private function openSite(string $slug): Workspace
    {
        $w = $this->shop($slug);
        abort_unless($w->setting('site.on') || $this->isMember($w), 404);

        return $w;
    }

    public function blog(string $slug)
    {
        $w = $this->openSite($slug);
        $q = fn () => SitePage::where('type', 'post')->where('is_published', true)->where('published_at', '<=', now());
        $cat = (string) request('kategori');

        return view('site.blog', ['ws' => $w, 'cat' => $cat, 'cats' => $q()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'), 'rows' => $q()->when($cat !== '', fn ($x) => $x->where('category', $cat))->latest('published_at')->paginate(12)->withPath(Site::url($w, 'blog'))->withQueryString()]);
    }

    public function post(string $slug, string $post)
    {
        $w = $this->openSite($slug);

        return $this->render($w, SitePage::where('type', 'post')->where('slug', $post)->firstOrFail(), 'blog/'.$post);
    }

    public function feed(string $slug)
    {
        $w = $this->openSite($slug);

        return response()->view('site.feed', ['ws' => $w, 'rows' => Site::posts(20)])->header('Content-Type', 'application/rss+xml; charset=utf-8');
    }

    public function sitemap(string $slug)
    {
        $w = $this->openSite($slug);
        $rows = SitePage::whereIn('type', ['landing', 'post'])->where('is_published', true)->where('in_index', true)->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))->limit(5000)->get(['type', 'slug', 'updated_at']);

        return response()->view('site.sitemap', ['ws' => $w, 'rows' => $rows])->header('Content-Type', 'application/xml; charset=utf-8');
    }
}
