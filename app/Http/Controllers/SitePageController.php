<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\LeadForm;
use App\Models\Product;
use App\Models\SitePage;
use App\Omni\Media;
use App\Support\PageBlocks;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SitePageController extends Controller
{
    public const TYPES = ['landing' => 'Landing page', 'email' => 'Desain email'];

    public function index(Request $r)
    {
        $type = $r->query('jenis') === 'email' ? 'email' : 'landing';

        return view('site.index', ['type' => $type, 'rows' => SitePage::where('type', $type)->latest('updated_at')->get(), 'templates' => PageBlocks::templates()[$type]]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['type' => 'required|in:landing,email', 'name' => 'required|string|max:120', 'template' => 'required|string|max:20']);
        $t = PageBlocks::templates()[$d['type']][$d['template']] ?? abort(422);
        $p = SitePage::create(['type' => $d['type'], 'name' => $d['name'], 'title' => $d['name'], 'slug' => $d['type'] === 'landing' ? $this->slug($d['name']) : null, 'blocks' => $t[1], 'theme' => ['color' => Tenant::get()->color]]);

        return redirect()->route('site.edit', $p);
    }

    private function slug(string $s, int $except = 0): string
    {
        $s = Str::limit(Str::slug($s) ?: 'halaman', 80, '');
        $x = $s;
        while (SitePage::where('slug', $x)->where('id', '!=', $except)->exists()) {
            $x = $s.'-'.Str::lower(Str::random(4));
        }

        return $x;
    }

    public function edit(SitePage $page)
    {
        return view('site.edit', ['p' => $page, 'defs' => collect(PageBlocks::all())->filter(fn ($d) => in_array($d[2], ['both', $page->type], true))->map(fn ($d) => ['name' => $d[0], 'icon' => $d[1], 'fields' => $d[3], 'data' => (object) $d[4]]),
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
        $d = $r->validate(['name' => 'required|string|max:120', 'title' => 'nullable|string|max:120', 'description' => 'nullable|string|max:300', 'slug' => 'nullable|string|max:100', 'is_published' => 'boolean']);
        $page->update(['blocks' => $b, 'theme' => $t, 'slug' => $page->type === 'landing' ? $this->slug($d['slug'] ?? $d['name'], $page->id) : null, 'is_published' => $page->type === 'landing' && $r->boolean('is_published')] + $d);

        return response()->json(['text' => $page->is_published ? 'Disimpan dan sudah bisa dibuka umum' : 'Disimpan', 'slug' => $page->slug, 'url' => $page->type === 'landing' ? $page->url() : null]);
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
}
