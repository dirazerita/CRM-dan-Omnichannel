<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetWorkspace;
use App\Models\ApiToken;
use App\Models\Call;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\Order;
use App\Models\Pipeline;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\Visit;
use App\Models\Workspace;
use App\Services\Deals;
use App\Support\Phone;
use App\Support\Tenant;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Data untuk aplikasi Android dan iOS. */
class MobileController extends Controller
{
    /** Masuk dengan email dan kata sandi. Hasilnya token milik satu perangkat. */
    public function login(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string', 'code' => 'nullable|string|max:10', 'device' => 'required|string|max:80']);
        $key = 'masuk:'.mb_strtolower($d['email']).'|'.$r->ip();
        abort_if(RateLimiter::tooManyAttempts($key, 6), 429, 'Terlalu banyak percobaan. Coba lagi dalam '.ceil(RateLimiter::availableIn($key) / 60).' menit.');
        $u = User::where('email', mb_strtolower($d['email']))->first();
        if (! $u || ! Hash::check($d['password'], $u->password)) {
            RateLimiter::hit($key, 600);
            abort(422, 'Email atau kata sandi salah.');
        }
        if ($u->two_factor_enabled_at) {
            if (empty($d['code'])) {
                return response()->json(['message' => 'Masukkan kode dari aplikasi autentikator.', 'need_code' => true], 428);
            }
            if (! Totp::check((string) $u->two_factor_secret, $d['code'])) {
                RateLimiter::hit($key, 600);
                abort(422, 'Kode salah atau sudah kedaluwarsa.');
            }
        }
        RateLimiter::clear($key);
        $w = $u->workspaces()->wherePivot('is_active', true)->orderByRaw('workspaces.id = ? desc', [(int) $u->current_workspace_id])->first();
        abort_unless($w, 422, 'Akun ini belum punya ruang kerja.');

        return $this->issue($u, $w, $d['device']);
    }

    /** Masuk dengan kode dari web. Dipakai juga oleh bisnis yang mewajibkan SSO. */
    public function pair(Request $r)
    {
        $d = $r->validate(['code' => 'required|string|max:20', 'device' => 'required|string|max:80']);
        $key = 'kode-hp:'.$r->ip();
        abort_if(RateLimiter::tooManyAttempts($key, 8), 429, 'Terlalu banyak percobaan. Coba lagi dalam beberapa menit.');
        $x = \Illuminate\Support\Facades\Cache::pull('sambung-hp:'.hash('sha256', Str::upper(preg_replace('/[^a-z0-9]/i', '', $d['code']))));
        if (! $x) {
            RateLimiter::hit($key, 600);
            abort(422, 'Kode salah atau sudah lewat. Buat kode baru di web, menu Profil.');
        }
        $u = User::findOrFail($x['u']);
        abort_unless($u->membership($x['w'])?->is_active, 422, 'Akun ini sudah tidak aktif di bisnis itu.');

        return $this->issue($u, Workspace::findOrFail($x['w']), $d['device'], $x['sso']);
    }

    private function issue(User $u, Workspace $w, string $device, bool $sso = false): array
    {
        Tenant::set($w);
        auth()->setUser($u);
        abort_unless(SetWorkspace::ipAllowed($w, $u, request()->ip()), 403, 'Akses dari alamat IP ini tidak diizinkan.');
        abort_if(Tenant::setting('security.require_2fa') && ! $u->two_factor_enabled_at, 422, 'Ruang kerja ini mewajibkan kode dua langkah. Aktifkan dulu lewat web di menu Profil.');
        abort_if(! $sso && $w->setting('sso.on') && $w->setting('sso.only') && $u->membership($w->id)?->role_key !== 'owner', 422, 'Bisnis ini mewajibkan SSO. Masuk di web dulu, lalu buat kode aplikasi HP di menu Profil.');
        $plain = 'crm_'.Str::random(48);
        ApiToken::create(['user_id' => $u->id, 'name' => 'Aplikasi: '.$device, 'token_hash' => hash('sha256', $plain), 'hint' => substr($plain, -4), 'can_write' => true, 'is_sso' => $sso]);

        return ['token' => $plain] + $this->profile($u, $w);
    }

    private function profile(User $u, Workspace $w): array
    {
        return ['user' => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'status' => $u->membership()?->availability ?? 'online'], 'workspace' => ['id' => $w->id, 'name' => $w->name, 'demo' => (bool) $w->is_demo, 'color' => $w->color],
            'workspaces' => $u->workspaces()->wherePivot('is_active', true)->get()->map(fn ($x) => ['id' => $x->id, 'name' => $x->name])->values(),
            'can' => ['inbox' => izin('inbox.view'), 'contacts' => izin('contacts.view'), 'edit_contacts' => izin('contacts.edit'), 'deals' => izin('deals.view'), 'edit_deals' => izin('deals.edit'), 'calls' => izin('calls.use'), 'orders' => izin('commerce.view')]];
    }

    private function token(Request $r): ApiToken
    {
        return ApiToken::where('token_hash', hash('sha256', (string) $r->bearerToken()))->firstOrFail();
    }

    public function logout(Request $r)
    {
        $this->token($r)->delete();

        return ['ok' => true];
    }

    public function switch(Request $r, int $workspace)
    {
        $w = $r->user()->workspaces()->wherePivot('is_active', true)->where('workspaces.id', $workspace)->firstOrFail();
        $old = $this->token($r);
        abort_if($old->is_sso, 422, 'Anda masuk lewat SSO, jadi aplikasi ini hanya untuk satu bisnis. Keluar dulu untuk berpindah.');
        $new = $this->issue($r->user(), $w, Str::after($old->name, 'Aplikasi: '));
        ApiToken::withoutGlobalScope('workspace')->whereKey($old->id)->delete();

        return $new;
    }

    public function home(Request $r)
    {
        $u = $r->user();
        $day = now(tz())->startOfDay()->utc();
        $end = now(tz())->endOfDay()->utc();
        $c = fn () => Conversation::visibleTo($u)->where('status', 'open');
        $cards = [];
        if (izin('inbox.view')) {
            $cards[] = ['key' => 'inbox', 'label' => 'Chat menunggu balasan', 'value' => (string) $c()->whereNotNull('waiting_since')->count()];
            $cards[] = ['key' => 'inbox', 'label' => 'Chat milik saya', 'value' => (string) $c()->where('assignee_id', $u->id)->count()];
        }
        $cards[] = ['key' => 'tasks', 'label' => 'Tugas hari ini', 'value' => (string) Task::where('user_id', $u->id)->whereNull('done_at')->where('due_at', '<=', $end)->count()];
        if (izin('commerce.view')) {
            $cards[] = ['key' => 'orders', 'label' => 'Penjualan lunas hari ini', 'value' => rupiah(Order::where('payment_status', 'paid')->where('paid_at', '>=', $day)->sum('total'))];
        }
        if (izin('deals.view')) {
            $cards[] = ['key' => 'deals', 'label' => 'Nilai deal terbuka', 'value' => 'Rp'.ringkas(Deal::where('status', 'open')->when(! izin('deals.all'), fn ($q) => $q->where('owner_id', $u->id))->sum('value'))];
        }
        if (izin('calls.use')) {
            $cards[] = ['key' => 'calls', 'label' => 'Telepon tidak terjawab', 'value' => (string) Call::where('direction', 'in')->where('status', 'no-answer')->where('created_at', '>=', $day)->count()];
        }

        return $this->profile($u, Tenant::get()) + ['cards' => $cards, 'tasks' => $this->taskRows(Task::where('user_id', $u->id)->whereNull('done_at')->orderByRaw('due_at is null')->orderBy('due_at')->limit(5)), 'unread' => UserNotification::where('user_id', $u->id)->whereNull('read_at')->count(),
            'phone_mode' => DB::table('workspace_user')->where('workspace_id', Tenant::id())->where('user_id', $u->id)->value('phone_mode')];
    }

    /** Isian Firebase untuk aplikasi Android. Tanpa ini, aplikasi memeriksa kabar sendiri secara berkala. */
    public function pushConfig()
    {
        $c = \App\Services\AppPush::config();

        return ['fcm' => isset($c['fcm']) ? ($c['app'] ?? null) : null, 'apns' => isset($c['apns'])];
    }

    public function pushRegister(Request $r)
    {
        $d = $r->validate(['platform' => 'required|in:android,ios', 'token' => ['required', 'string', 'max:500', 'regex:/^[A-Za-z0-9_:\-]+$/'], 'env' => 'nullable|in:sandbox,production']);
        // Satu perangkat satu pendaftaran, supaya akun lama di HP yang sama berhenti menerima kabar.
        ApiToken::withoutGlobalScope('workspace')->where('push_token', $d['token'])->update(['push_token' => null]);
        $this->token($r)->update(['push_platform' => $d['platform'], 'push_token' => $d['token'], 'push_env' => $d['env'] ?? 'production']);

        return ['ok' => true, 'active' => \App\Services\AppPush::reachable($r->user()->id)];
    }

    /** Kabar baru sejak id terakhir, untuk notifikasi di HP. */
    public function news(Request $r)
    {
        $u = $r->user();
        $after = $r->integer('after');
        $q = UserNotification::where('user_id', $u->id);
        $rows = (clone $q)->when($after, fn ($x) => $x->where('id', '>', $after))->latest('id')->limit(30)->get();
        $chats = izin('inbox.view') ? Conversation::visibleTo($u)->with('contact:id,workspace_id,name')->where('status', 'open')->where('unread_count', '>', 0)->where('last_direction', 'in')->where(fn ($w) => $w->where('assignee_id', $u->id)->orWhereNull('assignee_id'))->where('bot_active', false)
            ->when($r->query('since'), fn ($x, $v) => $x->where('last_message_at', '>', \Carbon\Carbon::createFromTimestamp((int) $v)))->latest('last_message_at')->limit(15)->get() : collect();

        return ['now' => now()->timestamp, 'last' => (int) (clone $q)->max('id'), 'items' => $rows->map(fn ($n) => ['id' => $n->id, 'title' => $n->title, 'body' => $n->body, 'read' => (bool) $n->read_at, 'at' => lalu($n->created_at), 'conversation' => preg_match('/[?&]c=(\d+)/', (string) $n->url, $m) ? (int) $m[1] : null]),
            'chats' => $chats->map(fn ($c) => ['id' => $c->id, 'name' => $c->contact->name, 'text' => $c->last_preview, 'unread' => $c->unread_count])];
    }

    // ------------------------------------------------------------------ kontak

    public function contacts(Request $r)
    {
        $p = Contact::with('tags')->search($r->query('q'))->orderBy('name')->simplePaginate(40);

        return ['items' => collect($p->items())->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->shownPhone(), 'city' => $c->city, 'tags' => $c->tags->pluck('name')]), 'more' => $p->hasMorePages()];
    }

    public function contact(int $id)
    {
        $c = Contact::with('tags', 'company', 'stage', 'owner')->findOrFail($id);

        return ['id' => $c->id, 'name' => $c->name, 'phone' => $c->shownPhone(), 'email' => $c->shownEmail(), 'dial' => izin('contacts.reveal') && $c->phone ? '+'.$c->phone : null, 'tags' => $c->tags->pluck('name'),
            'facts' => collect(['Perusahaan' => $c->company?->name, 'Kota' => $c->city, 'Alamat' => $c->address, 'Tahap' => $c->stage?->name, 'Pemilik' => $c->owner?->name, 'Belanja' => $c->orders_count ? rupiah($c->orders_total).' dari '.$c->orders_count.' pesanan' : null, 'Poin' => $c->points ? angka($c->points) : null])->filter()->map(fn ($v, $k) => ['label' => $k, 'value' => $v])->values(),
            'chats' => izin('inbox.view') ? Conversation::visibleTo(auth()->user())->with('channel')->where('contact_id', $c->id)->latest('last_message_at')->limit(5)->get()->map(fn ($x) => ['id' => $x->id, 'channel' => $x->channel->name, 'text' => $x->last_preview]) : [],
            'deals' => izin('deals.view') ? Deal::with('stage')->where('contact_id', $c->id)->when(! izin('deals.all'), fn ($q) => $q->where('owner_id', auth()->id()))->latest('id')->limit(5)->get()->map(fn ($d) => ['id' => $d->id, 'title' => $d->title, 'value' => rupiah($d->value), 'stage' => $d->status === 'open' ? $d->stage?->name : ($d->status === 'won' ? 'Menang' : 'Kalah')]) : [],
            'tickets' => izin('tickets.view') ? Ticket::where('contact_id', $c->id)->latest('id')->limit(5)->get()->map(fn ($t) => ['id' => $t->id, 'title' => $t->subject, 'status' => Ticket::STATUSES[$t->status]]) : [],
            'history' => \App\Models\Timeline::where('contact_id', $c->id)->latest('id')->limit(15)->get()->map(fn ($t) => ['title' => $t->title, 'at' => waktu($t->created_at)])];
    }

    public function storeContact(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:150', 'phone' => 'nullable|string|max:30', 'email' => 'nullable|email|max:190', 'city' => 'nullable|string|max:100']);
        $p = Phone::normalize($d['phone'] ?? null);
        abort_if(! empty($d['phone']) && ! $p, 422, 'Nomor HP tidak dikenali.');
        if ($p && ($old = Contact::where('phone', $p)->first())) {
            abort(422, 'Nomor ini sudah dipakai '.$old->name.'.');
        }
        \App\Support\Quota::check('contacts');
        $c = Contact::create(['name' => $d['name'], 'phone' => $p, 'email' => $d['email'] ?? null, 'city' => $d['city'] ?? null, 'owner_id' => $r->user()->id, 'source' => 'manual', 'lifecycle_stage_id' => \App\Models\LifecycleStage::orderBy('position')->value('id')]);
        \App\Services\EventBus::fire('contact.created', ['contact' => $c]);

        return ['id' => $c->id];
    }

    // ------------------------------------------------------------------ tugas

    private function taskRows($q)
    {
        return $q->with('contact')->get()->map(fn ($t) => ['id' => $t->id, 'title' => $t->title, 'type' => Task::TYPES[$t->type] ?? 'Tugas', 'contact' => $t->contact?->name, 'contact_id' => $t->contact_id, 'due' => $t->due_at ? waktu($t->due_at, 'j M, H:i') : null, 'late' => $t->isOverdue(), 'done' => (bool) $t->done_at, 'priority' => $t->priority]);
    }

    public function tasks(Request $r)
    {
        $q = Task::where('user_id', $r->user()->id);

        return ['items' => $this->taskRows($r->boolean('done') ? $q->whereNotNull('done_at')->latest('done_at')->limit(50) : $q->whereNull('done_at')->orderByRaw('due_at is null')->orderBy('due_at')->limit(200))];
    }

    public function storeTask(Request $r)
    {
        $d = $r->validate(['title' => 'required|string|max:190', 'type' => 'nullable|in:'.implode(',', array_keys(Task::TYPES)), 'due_at' => 'nullable|date', 'contact_id' => ['nullable', $this->own('contacts')]]);
        $t = Task::create(['title' => $d['title'], 'type' => $d['type'] ?? 'todo', 'contact_id' => $d['contact_id'] ?? null, 'user_id' => $r->user()->id, 'created_by' => $r->user()->id, 'due_at' => dari_lokal($d['due_at'] ?? null)]);

        return ['id' => $t->id];
    }

    // ------------------------------------------------------------------ deal

    public function deals(Request $r)
    {
        $p = Pipeline::with('stages')->when($r->integer('pipeline'), fn ($q, $v) => $q->whereKey($v))->orderBy('id')->firstOrFail();
        $rows = Deal::with('contact')->where('pipeline_id', $p->id)->where('status', 'open')->when(! izin('deals.all'), fn ($q) => $q->where('owner_id', $r->user()->id))->latest('updated_at')->limit(300)->get()->groupBy('stage_id');

        return ['pipeline' => $p->name, 'pipelines' => Pipeline::orderBy('id')->get(['id', 'name']), 'stages' => $p->stages->sortBy('position')->values()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'total' => 'Rp'.ringkas($rows->get($s->id)?->sum('value') ?? 0),
            'deals' => ($rows->get($s->id) ?? collect())->map(fn ($d) => ['id' => $d->id, 'title' => $d->title, 'value' => rupiah($d->value), 'contact' => $d->contact?->name, 'contact_id' => $d->contact_id])->values()])];
    }

    public function moveDeal(Request $r, int $id)
    {
        $d = Deal::when(! izin('deals.all'), fn ($q) => $q->where('owner_id', $r->user()->id))->findOrFail($id);
        $v = $r->validate(['stage_id' => ['nullable', $this->own('stages')], 'status' => 'nullable|in:won,lost', 'reason' => 'nullable|string|max:190']);
        if (! empty($v['status'])) {
            abort_if($v['status'] === 'lost' && empty($v['reason']), 422, 'Tulis alasan kalahnya.');
            Deals::close($d, $v['status'] === 'won', $v['reason'] ?? null);
        } elseif (! empty($v['stage_id'])) {
            Deals::move($d, (int) $v['stage_id']);
        }

        return ['ok' => true];
    }

    // ------------------------------------------------------------------ telepon dan kunjungan

    public function calls(Request $r)
    {
        return ['items' => Call::with('contact')->where(fn ($q) => $q->where('user_id', $r->user()->id)->orWhere(fn ($x) => $x->where('direction', 'in')->where('status', 'no-answer')))->orderByDesc('created_at')->limit(60)->get()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name(), 'contact_id' => $c->contact_id, 'in' => $c->direction === 'in', 'status' => Call::STATUSES[$c->status] ?? $c->status, 'missed' => $c->status === 'no-answer', 'duration' => $c->duration ? durasi($c->duration) : null, 'at' => waktu($c->created_at, 'j M, H:i'), 'whatsapp' => $c->kind === 'whatsapp', 'demo' => $c->is_simulated]),
            'mode' => DB::table('workspace_user')->where('workspace_id', Tenant::id())->where('user_id', $r->user()->id)->value('phone_mode')];
    }

    public function visits(Request $r)
    {
        $q = Visit::with('contact')->where('user_id', $r->user()->id);
        $row = fn ($v) => ['id' => $v->id, 'contact' => $v->contact?->name, 'address' => collect([$v->contact?->address, $v->contact?->city])->filter()->implode(', '), 'purpose' => $v->purpose, 'planned' => $v->planned_at ? waktu($v->planned_at, 'j M, H:i') : null, 'in' => $v->checked_in_at ? waktu($v->checked_in_at, 'j M, H:i') : null, 'out' => $v->checked_out_at ? waktu($v->checked_out_at, 'H:i') : null, 'result' => $v->result];

        return ['open' => ($o = (clone $q)->whereNotNull('checked_in_at')->whereNull('checked_out_at')->latest('checked_in_at')->first()) ? $row($o) : null, 'planned' => (clone $q)->whereNull('checked_in_at')->orderBy('planned_at')->limit(50)->get()->map($row), 'done' => (clone $q)->whereNotNull('checked_out_at')->latest('checked_out_at')->limit(20)->get()->map($row)];
    }
}
