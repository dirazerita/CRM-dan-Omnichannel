<?php

namespace App\Http\Controllers;

use App\Ai\Knowledge;
use App\Models\KbArticle;
use App\Models\KbCategory;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class KbController extends Controller
{
    public function index(Request $r)
    {
        return view('kb.index', ['rows' => KbArticle::with('category', 'user')->when($r->query('q'), fn ($q, $v) => $q->where('title', 'like', "%{$v}%"))->when($r->query('kategori'), fn ($q, $v) => $q->where('kb_category_id', $v))->latest('updated_at')->paginate(30)->withQueryString(), 'cats' => KbCategory::orderBy('position')->pluck('name', 'id'), 'url' => route('public.help', Tenant::get()->slug)]);
    }

    public function edit(Request $r, ?KbArticle $article = null)
    {
        return view('kb.edit', ['a' => $article?->exists ? $article : null, 'cats' => KbCategory::orderBy('position')->pluck('name', 'id'), 'title' => $r->query('judul')]);
    }

    public function save(Request $r, ?KbArticle $article = null)
    {
        $d = $r->validate(['title' => 'required|string|max:190', 'kb_category_id' => ['nullable', $this->own('kb_categories')], 'excerpt' => 'nullable|string|max:500', 'body' => 'required|string|max:200000', 'status' => 'required|in:draft,published', 'is_internal' => 'boolean', 'use_for_ai' => 'boolean']);
        $a = $article?->exists ? $article : new KbArticle(['user_id' => $r->user()->id]);
        if (! $a->exists) {
            $s = Str::slug($d['title']) ?: 'artikel';
            $a->slug = KbArticle::where('slug', $s)->exists() ? $s.'-'.Str::lower(Str::random(4)) : $s;
        }
        $a->fill($d)->save();
        Knowledge::indexArticle($a);

        return redirect()->route('kb.edit', $a)->with('ok', 'Artikel disimpan');
    }

    public function destroy(KbArticle $article)
    {
        Knowledge::forget('article', $article->id);
        $article->delete();

        return redirect()->route('kb.index')->with('ok', 'Artikel dihapus');
    }
}
