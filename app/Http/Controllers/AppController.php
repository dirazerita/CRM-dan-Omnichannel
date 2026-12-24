<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\KbArticle;
use App\Models\Message;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\UserNotification;
use App\Models\Workspace;
use App\Services\Setup;
use App\Support\Nav;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AppController extends Controller
{
    public function manifest()
    {
        $ws = auth()->user() ? Workspace::find(auth()->user()->current_workspace_id) : null;

        return response()->json(['name' => $ws?->name ?? config('app.name'), 'short_name' => mb_substr($ws?->name ?? 'CRM', 0, 12), 'start_url' => '/app', 'scope' => '/', 'display' => 'standalone', 'background_color' => '#f3f6f4', 'theme_color' => $ws?->color ?? '#0b6b53', 'lang' => 'id',
            'icons' => [['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'], ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable']],
            'shortcuts' => [['name' => 'Inbox', 'url' => '/app/inbox'], ['name' => 'Kontak', 'url' => '/app/kontak']]], options: JSON_UNESCAPED_SLASHES)->header('Content-Type', 'application/manifest+json');
    }

    public function search(Request $r)
    {
        $q = trim((string) $r->query('q'));
        $u = $r->user();
        $menu = collect(Nav::items())->flatten(1)->map(fn ($l) => ['type' => 'Menu', 'title' => $l['label'], 'note' => '', 'url' => $l['url']]);
        if (mb_strlen($q) < 2) {
            return $menu->take(8)->values();
        }
        $like = '%'.$q.'%';
        $out = $menu->filter(fn ($l) => str_contains(mb_strtolower($l['title']), mb_strtolower($q)))->take(4);
        if (izin('contacts.view')) {
            $out = $out->concat(Contact::search($q)->limit(6)->get()->map(fn ($c) => ['type' => 'Kontak', 'title' => $c->name, 'note' => $c->shownPhone() ?? $c->shownEmail(), 'url' => route('contacts.show', $c)]));
        }
        if (izin('deals.view')) {
            $out = $out->concat(Deal::where('title', 'like', $like)->when(! izin('deals.all'), fn ($x) => $x->where('owner_id', $u->id))->limit(4)->get()->map(fn ($d) => ['type' => 'Deal', 'title' => $d->title, 'note' => rupiah($d->value), 'url' => route('deals.show', $d)]));
        }
        if (izin('tickets.view')) {
            $out = $out->concat(Ticket::where(fn ($w) => $w->where('number', 'like', $like)->orWhere('subject', 'like', $like))->limit(4)->get()->map(fn ($t) => ['type' => 'Tiket', 'title' => $t->subject, 'note' => $t->number, 'url' => route('tickets.show', $t)]));
        }
        if (izin('commerce.view')) {
            $out = $out->concat(Order::where(fn ($w) => $w->where('number', 'like', $like)->orWhere('awb', $q))->limit(4)->get()->map(fn ($o) => ['type' => 'Pesanan', 'title' => $o->number, 'note' => rupiah($o->total), 'url' => route('orders.show', $o)]));
        }
        if (izin('inbox.view') && mb_strlen($q) >= 3) {
            $out = $out->concat(Message::whereIn('direction', ['in', 'out'])->where('body', 'like', $like)->whereHas('conversation', fn ($c) => $c->visibleTo($u))->with('conversation.contact')->latest('id')->limit(5)->get()
                ->map(fn ($m) => ['type' => 'Chat', 'title' => $m->conversation->contact->name, 'note' => $m->preview(), 'url' => route('inbox', ['c' => $m->conversation_id])]));
        }
        if (izin('kb.edit')) {
            $out = $out->concat(KbArticle::where('title', 'like', $like)->limit(3)->get()->map(fn ($a) => ['type' => 'Artikel', 'title' => $a->title, 'note' => '', 'url' => route('kb.edit', $a)]));
        }

        return $out->values();
    }

    public function notifications(Request $r)
    {
        $q = fn () => UserNotification::where('user_id', $r->user()->id);

        return ['items' => $q()->latest('id')->limit(20)->get()->map(fn ($n) => ['id' => $n->id, 'title' => $n->title, 'body' => $n->body, 'url' => $n->url, 'read' => (bool) $n->read_at, 'ago' => lalu($n->created_at)]),
            'unread' => $q()->whereNull('read_at')->count(), 'waiting' => \App\Models\Conversation::visibleTo($r->user())->where('status', 'open')->where('unread_count', '>', 0)->count()];
    }

    public function readAll(Request $r)
    {
        UserNotification::where('user_id', $r->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return $this->done('Semua ditandai dibaca');
    }

    public function subscribe(Request $r)
    {
        $d = $r->validate(['endpoint' => 'required|url|starts_with:https://|max:1000', 'keys.p256dh' => 'required|string|max:200', 'keys.auth' => 'required|string|max:100']);
        DB::table('push_subscriptions')->updateOrInsert(['endpoint_hash' => hash('sha256', $d['endpoint'])], ['user_id' => $r->user()->id, 'endpoint' => $d['endpoint'], 'p256dh' => $d['keys']['p256dh'], 'auth' => $d['keys']['auth'], 'created_at' => now(), 'updated_at' => now()]);

        return $this->done('Notifikasi aktif');
    }

    public function status(Request $r)
    {
        $d = $r->validate(['status' => 'required|in:online,away,offline']);
        DB::table('workspace_user')->where('workspace_id', Tenant::id())->where('user_id', $r->user()->id)->update(['availability' => $d['status'], 'updated_at' => now()]);

        return $this->done('Status diubah');
    }

    public function switch(Request $r, int $id)
    {
        abort_unless($r->user()->membership($id)?->is_active, 403);
        $r->user()->update(['current_workspace_id' => $id]);

        return redirect()->route('dashboard');
    }

    public function storeWorkspace(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:100']);
        $ws = Setup::workspace($d['name'], $r->user());
        $r->user()->update(['current_workspace_id' => $ws->id]);

        return redirect()->route('dashboard')->with('ok', 'Ruang kerja '.$ws->name.' siap dipakai');
    }
}
