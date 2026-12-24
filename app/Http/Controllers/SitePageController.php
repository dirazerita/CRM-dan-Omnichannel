<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\LeadForm;
use App\Models\Product;
use App\Models\SitePage;
use App\Omni\Media;
use App\Support\PageBlocks;
use App\Support\Site;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SitePageController extends Controller
{
    public const TYPES = ['landing' => 'Halaman', 'post' => 'Artikel', 'email' => 'Desain email'];

    public function index(Request $r)
    {
        $type = isset(self::TYPES[$r->query('jenis')]) ? $r->query('jenis') : 'landing';

        return view('site.index', ['type' => $type, 'rows' => SitePage::where('type', $type)->latest('updated_at')->get(), 'templates' => PageBlocks::templates()[$type], 'site' => (bool) Tenant::setting('site.on'), 'home' => (int) Tenant::setting('site.home')]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['type' => 'required|in:landing,post,email', 'name' => 'required|string|max:120', 'template' => 'required|string|max:20']);
        $t = PageBlocks::templates()[$d['type']][$d['template']] ?? abort(422);
        $p = SitePage::create(['type' => $d['type'], 'name' => $d['name'], 'title' => $d['name'], 'slug' => $d['type'] !== 'email' ? $this->slug($d['name']) : null, 'blocks' => $t[1], 'theme' => ['color' => Tenant::get()->color]]);

        return redirect()->route('site.edit', $p);
    }

    private function slug(string $s, int $except = 0): string
    {
        $s = Str::limit(Str::slug($s) ?: 'halaman', 80, '');
        $x = $s;
        // Kata ini dipakai alamat situs sendiri.
        in_array($x, ['blog', 'situs', 'sitemap'], true) && $x .= '-1';
        while (SitePage::where('slug', $x)->where('id', '!=', $except)->exists()) {
            $x = $s.'-'.Str::lower(Str::random(4));
        }

        return $x;
    }

    public function edit(SitePage $page)
    {
        return view('site.edit', ['p' => $page, 'defs' => collect(PageBlocks::all())->filter(fn ($d) => in_array($d[2], ['both', PageBlocks::kind($page->type)], true))->map(fn ($d) => ['name' => $d[0], 'icon' => $d[1], 'fields' => $d[3], 'data' => (object) $d[4]]),
            'forms' => LeadForm::where('is_active', true)->orderBy('name')->get(['id', 'name']), 'products' => Product::where('is_active', true)->orderBy('name')->get(['id', 'name'])]);
    }

    private function input(Request $r, SitePage $p): array
    {
        $d = $r->validate(['blocks' => 'present|array|max:60', 'color' => ['nullable', 'regex:/^#[0-9a-f]{6}$/i']]);

        return [PageBlocks::clean($d['blocks'], $p->type), ['color' => $d['color'] ?? Tenant::get()->color]];
    }

    public function preview(Request $r, SitePage $page)
    {
        [$b, $t] = $this->input($r, $page);

        return response()->json(['html' => $page->type === 'email' ? PageBlocks::email($b, $t, edit: true) : view('site.show', ['p' => $page, 'body' => PageBlocks::web($b, $t, true), 'theme' => $t, 'ws' => Tenant::get(), 'edit' => true])->render()]);
    }

    public function update(Request $r, SitePage $page)
    {
        [$b, $t] = $this->input($r, $page);
        $d = $r->validate(['name' => 'required|string|max:120', 'title' => 'nullable|string|max:120', 'description' => 'nullable|string|max:300', 'slug' => 'nullable|string|max:100', 'is_published' => 'boolean', 'in_index' => 'boolean', 'category' => 'nullable|string|max:80', 'cover' => 'nullable|string|max:300', 'published_at' => 'nullable|date']);
        $live = $page->type !== 'email' && $r->boolean('is_published');
        if ($page->type === 'post') {
            $d['cover'] = PageBlocks::image($d['cover'] ?? null);
            // Artikel tanpa tanggal terbit sekarang. Tanggal di depan berarti terbit nanti.
            $d['published_at'] = ! empty($d['published_at']) ? dari_lokal($d['published_at']) : ($live ? ($page->published_at ?? now()) : null);
        } else {
            unset($d['category'], $d['cover'], $d['published_at']);
        }
        $page->update(['blocks' => $b, 'theme' => $t, 'slug' => $page->type !== 'email' ? $this->slug(($d['slug'] ?? null) ?: $d['name'], $page->id) : null, 'is_published' => $live, 'in_index' => $r->boolean('in_index', true)] + $d);

        return response()->json(['text' => ! $page->is_published ? 'Disimpan' : ($page->published_at?->isFuture() ? 'Disimpan, terbit '.waktu($page->published_at, 'j F Y H:i') : 'Disimpan dan sudah bisa dibuka umum'), 'slug' => $page->slug, 'url' => $page->type !== 'email' ? $page->url() : null, 'published_at' => $page->published_at ? waktu($page->published_at, 'Y-m-d\TH:i') : null]);
    }

    public function image(Request $r)
    {
        $r->validate(['file' => 'required|image|mimes:jpg,jpeg,png,webp,gif|max:5120'], ['file.max' => 'Ukuran gambar maksimal 5 MB.']);
        $m = Media::upload($r->file('file'), Tenant::id());

        return ['path' => $m['path'], 'url' => asset('storage/'.$m['path'])];
    }

    public function copy(SitePage $page)
    {
        $n = $page->replicate(['views'])->fill(['name' => Str::limit($page->name, 110, '').' salinan', 'slug' => $page->slug ? $this->slug($page->slug) : null, 'is_published' => false]);
        $n->save();

        return redirect()->route('site.edit', $n)->with('ok', 'Salinan dibuat');
    }

    public function destroy(SitePage $page)
    {
        abort_if(Campaign::where('site_page_id', $page->id)->whereIn('status', ['scheduled', 'sending', 'paused'])->exists(), 422, 'Desain ini masih dipakai broadcast yang belum selesai.');
        $page->delete();

        return redirect()->route('site.index', ['jenis' => $page->type])->with('ok', 'Halaman dihapus');
    }

    // ------------------------------------------------------------------ situs: menu, beranda, dan domain

    public function site()
    {
        $w = Tenant::get();

        return view('site.config', ['w' => $w, 'pages' => SitePage::where('type', 'landing')->orderBy('name')->get(['id', 'name', 'is_published']), 'cfg' => ['menu' => $w->setting('site.menu') ?? [['label' => 'Beranda', 'to' => 'home', 'items' => []], ['label' => 'Toko', 'to' => 'store', 'items' => []], ['label' => 'Blog', 'to' => 'blog', 'items' => []]]]]);
    }

    public function saveSite(Request $r)
    {
        $w = Tenant::get();
        $to = ['nullable', 'string', 'max:500', function ($a, $v, $fail) {
            [$k, $x] = array_pad(explode(':', (string) $v, 2), 2, '');
            $ok = isset(Site::LINKS[$k]) || ($k === 'page' && SitePage::where('type', 'landing')->whereKey((int) $x)->exists()) || ($k === 'url' && PageBlocks::url($x));
            $ok || $fail('Tujuan menu belum benar. Tautan luar harus diawali https://');
        }];
        $d = $r->validate(['on' => 'boolean', 'home' => ['nullable', $this->own('site_pages')], 'blog_title' => 'nullable|string|max:80', 'footer' => 'nullable|string|max:2000', 'cta_label' => 'nullable|string|max:40', 'cta_url' => 'nullable|string|max:500', 'domain' => ['nullable', 'string', 'max:150', 'regex:/^(?=.{4,150}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i'],
            'socials' => 'array', 'socials.*' => 'nullable|url|max:300', 'menu' => 'array|max:12', 'menu.*.label' => 'required|string|max:40', 'menu.*.to' => $to, 'menu.*.items' => 'array|max:12', 'menu.*.items.*.label' => 'required|string|max:40', 'menu.*.items.*.to' => $to], ['domain.regex' => 'Tulis domainnya saja, misalnya www.bisnisanda.com', 'menu.*.label.required' => 'Setiap menu perlu nama.', 'menu.*.items.*.label.required' => 'Setiap submenu perlu nama.']);
        $host = $d['domain'] ?? null ? mb_strtolower($d['domain']) : null;
        if ($host) {
            abort_if($host === parse_url((string) config('app.url'), PHP_URL_HOST), 422, 'Itu alamat aplikasi ini. Pakai domain lain untuk situs Anda.');
            abort_if(\App\Models\Workspace::where('site_domain', $host)->where('id', '!=', $w->id)->exists(), 422, 'Domain itu sudah dipakai bisnis lain di server ini.');
        }
        abort_if(! empty($d['cta_url']) && ! PageBlocks::url($d['cta_url']), 422, 'Tautan tombol harus diawali https://');
        \Illuminate\Support\Facades\Cache::forget('situs-domain:'.sha1((string) $w->site_domain));
        $host && \Illuminate\Support\Facades\Cache::forget('situs-domain:'.sha1($host));
        $w->site_domain = $host;
        $row = fn ($m) => ['label' => $m['label'], 'to' => $m['to'] ?? ''];
        // Ditulis utuh, supaya menu yang dihapus tidak tertinggal.
        $w->settings = ['site' => ['on' => $r->boolean('on'), 'home' => isset($d['home']) ? (int) $d['home'] : null, 'menu' => array_map(fn ($m) => $row($m) + ['items' => array_map($row, array_values($m['items'] ?? []))], array_values($d['menu'] ?? [])), 'socials' => array_filter($d['socials'] ?? [])] + collect($d)->only('blog_title', 'footer', 'cta_label', 'cta_url')->all()] + ($w->settings ?? []);
        $w->save();

        return $r->expectsJson() ? response()->json(['text' => 'Situs disimpan', 'url' => Site::url($w, '', true)]) : $this->done('Situs disimpan');
    }
}
