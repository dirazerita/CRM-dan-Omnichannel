<?php

namespace App\Http\Controllers\PublicSite;

use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\Workspace;
use App\Services\Notifier;
use App\Services\Visitors;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** Forum pelanggan. Tulisan pengunjung diperiksa dulu kecuali moderasi dimatikan. */
class ForumController extends PublicController
{
    private function forum(string $slug): Workspace
    {
        $w = $this->shop($slug);
        abort_unless(Tenant::setting('community.on'), 404);

        return $w;
    }

    public static function categories(): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string) Tenant::setting('community.categories', "Tanya jawab\nTips\nSaran")))));
    }

    public function index(Request $r, string $slug)
    {
        $w = $this->forum($slug);
        $q = trim((string) $r->query('q'));

        return view('public.forum', ['ws' => $w, 'q' => $q, 'cat' => $r->query('kategori'), 'cats' => self::categories(), 'rows' => ForumTopic::whereIn('status', ['open', 'closed'])->when($q !== '', fn ($x) => $x->where(fn ($y) => $y->where('title', 'like', "%{$q}%")->orWhere('body', 'like', "%{$q}%")))->when($r->query('kategori'), fn ($x, $v) => $x->where('category', $v))->orderByDesc('is_pinned')->orderByDesc('last_at')->paginate(20)->withQueryString()]);
    }

    public function show(string $slug, int $topic)
    {
        $w = $this->forum($slug);
        $t = ForumTopic::whereIn('status', ['open', 'closed'])->findOrFail($topic);
        $t->timestamps = false;
        $t->increment('views');

        return view('public.forum-topic', ['ws' => $w, 't' => $t, 'posts' => $t->posts()->where('status', 'open')->orderByRaw('id = ? desc', [$t->answer_id ?? 0])->orderBy('id')->paginate(50)]);
    }

    /** @return array{0:string,1:\App\Models\Contact} */
    private function author(Request $r): array
    {
        $d = $r->validate(['name' => 'required|string|max:80', 'email' => 'required|email|max:190'], [], ['name' => 'nama']);
        $r->session()->put('forum', $d);
        // Nama tim tidak boleh dipakai pengunjung supaya jawaban resmi tidak bisa dipalsukan.
        abort_if(mb_stripos($d['name'], Tenant::get()->name) !== false || preg_match('/\b(admin|official|resmi|customer service|cs)\b/i', $d['name']), 422, 'Pakai nama Anda sendiri, bukan nama tim atau admin.');

        return [trim(strip_tags($d['name'])), Visitors::contact($d['name'], null, $d['email'], 'komunitas')];
    }

    private function status(): string
    {
        return Tenant::setting('community.moderate', true) ? 'pending' : 'open';
    }

    public function store(Request $r, string $slug)
    {
        $w = $this->forum($slug);
        if (filled($r->input('situs_web'))) {
            return back();
        }
        $d = $r->validate(['title' => 'required|string|max:190', 'body' => 'required|string|max:8000', 'category' => 'nullable|string|max:60'], [], ['title' => 'judul', 'body' => 'isi']);
        [$name, $k] = $this->author($r);
        abort_if($k->blocked_at, 403);
        $t = ForumTopic::create(['title' => $d['title'], 'body' => $d['body'], 'category' => in_array($d['category'] ?? '', self::categories(), true) ? $d['category'] : null, 'author' => $name, 'contact_id' => $k->id, 'status' => $this->status(), 'last_at' => now()]);
        Notifier::managers('Topik forum baru', $t->title, route('forum.index'));

        return $t->status === 'open' ? redirect()->route('public.forum.topic', [$w->slug, $t->id]) : redirect()->route('public.forum', $w->slug)->with('ok', 'Terima kasih. Topik Anda tampil setelah kami periksa.');
    }

    public function reply(Request $r, string $slug, int $topic)
    {
        $this->forum($slug);
        $t = ForumTopic::where('status', 'open')->findOrFail($topic);
        if (filled($r->input('situs_web'))) {
            return back();
        }
        $d = $r->validate(['body' => 'required|string|max:8000'], [], ['body' => 'isi']);
        [$name, $k] = $this->author($r);
        abort_if($k->blocked_at, 403);
        $p = ForumPost::create(['forum_topic_id' => $t->id, 'author' => $name, 'contact_id' => $k->id, 'body' => $d['body'], 'status' => $this->status()]);
        $p->status === 'open' ? $t->recount() : Notifier::managers('Balasan forum menunggu diperiksa', $t->title, route('forum.index'));

        return back()->with('ok', $p->status === 'open' ? 'Balasan terkirim.' : 'Terima kasih. Balasan Anda tampil setelah kami periksa.');
    }

    public function like(Request $r, string $slug, int $topic)
    {
        $this->forum($slug);
        $t = ForumTopic::whereIn('status', ['open', 'closed'])->findOrFail($topic);
        $x = $r->filled('post') ? $t->posts()->where('status', 'open')->findOrFail($r->integer('post')) : $t;
        $key = 'suka-'.($r->filled('post') ? 'p' : 't').$x->id;
        if (! session($key)) {
            $x->timestamps = false;
            $x->increment('likes');
            session([$key => true]);
        }

        return back();
    }
}
