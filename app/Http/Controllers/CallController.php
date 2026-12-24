<?php

namespace App\Http\Controllers;

use App\Models\AiAgent;
use App\Models\Call;
use App\Models\CallLeg;
use App\Models\CallMenu;
use App\Models\CallQueue;
use App\Models\Contact;
use App\Models\Dialer;
use App\Models\DialerTarget;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\Task;
use App\Services\Timelines;
use App\Support\Phone;
use App\Support\Tenant;
use App\Voice\CallFlow;
use App\Voice\Switchboard;
use App\Voice\TwilioGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CallController extends Controller
{
    /** Tanpa izin memantau, orang hanya melihat teleponnya sendiri dan yang belum terjawab. */
    private function visible()
    {
        return Call::query()->when(! izin('calls.monitor'), fn ($q) => $q->where(fn ($w) => $w->where('user_id', auth()->id())->orWhere(fn ($x) => $x->where('direction', 'in')->where('status', 'no-answer'))));
    }

    public function index(Request $r)
    {
        $tab = in_array($r->query('tab'), ['masuk', 'keluar', 'terlewat', 'pesan'], true) ? $r->query('tab') : '';
        $rows = $this->visible()->with('contact', 'user', 'queue')->when($r->query('siapa'), fn ($q, $v) => $q->where('user_id', $v))
            ->when($tab === 'masuk', fn ($q) => $q->where('direction', 'in'))->when($tab === 'keluar', fn ($q) => $q->where('direction', 'out'))
            ->when($tab === 'terlewat', fn ($q) => $q->where('direction', 'in')->where('status', 'no-answer'))->when($tab === 'pesan', fn ($q) => $q->whereNotNull('voicemail_url'))
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(30)->withQueryString();
        $day = now(tz())->startOfDay()->utc();

        return view('calls.index', ['rows' => $rows, 'tab' => $tab, 'contacts' => Contact::whereNotNull('phone')->orderBy('name')->limit(1000)->pluck('name', 'id'), 'people' => $this->people(), 'ready' => TwilioGateway::ready(),
            'today' => $this->visible()->where('created_at', '>=', $day)->get(['duration', 'status', 'direction', 'wait_seconds'])]);
    }

    public function show(Call $call)
    {
        abort_unless($this->visible()->whereKey($call->id)->exists(), 403);

        return view('calls.show', ['c' => $call->load('contact', 'user', 'queue', 'legs', 'conversation')]);
    }

    private function rules(): array
    {
        return ['contact_id' => ['nullable', $this->own('contacts')], 'direction' => 'required|in:in,out', 'minutes' => 'nullable|numeric|min:0|max:600', 'outcome' => 'nullable|string|max:100', 'note' => 'nullable|string|max:3000'];
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->rules());
        $k = Contact::find($d['contact_id'] ?? 0);
        Call::create(['contact_id' => $k?->id, 'phone' => $k?->phone, 'user_id' => $r->user()->id, 'direction' => $d['direction'], 'duration' => (int) round(60 * ($d['minutes'] ?? 0)), 'outcome' => $d['outcome'] ?? null, 'note' => $d['note'] ?? null, 'status' => ($d['minutes'] ?? 0) > 0 ? 'completed' : 'no-answer']);
        Timelines::add($k, 'call', ($d['direction'] === 'in' ? 'Telepon masuk' : 'Telepon keluar').(! empty($d['outcome']) ? ': '.$d['outcome'] : ''), $d['note'] ?? null);

        return $this->done('Panggilan dicatat');
    }

    /** Hasil dan catatan setelah telepon. Lama bicara hanya bisa diubah untuk panggilan yang dicatat sendiri. */
    public function update(Request $r, Call $call)
    {
        abort_unless($call->user_id === $r->user()->id || izin('calls.monitor'), 403);
        $d = $r->validate(['outcome' => 'nullable|string|max:100', 'note' => 'nullable|string|max:3000', 'direction' => 'nullable|in:in,out', 'minutes' => 'nullable|numeric|min:0|max:600', 'callback' => 'nullable|date']);
        $call->fill(['outcome' => $d['outcome'] ?? null, 'note' => $d['note'] ?? null]);
        if ($call->provider === 'manual') {
            $call->fill(['duration' => (int) round(60 * ($d['minutes'] ?? 0)), 'direction' => $d['direction'] ?? $call->direction, 'status' => ($d['minutes'] ?? 0) > 0 ? 'completed' : 'no-answer']);
        }
        $call->save();
        if (! empty($d['callback'])) {
            Task::create(['title' => 'Telepon lagi '.$call->name(), 'type' => 'call', 'contact_id' => $call->contact_id, 'user_id' => $r->user()->id, 'created_by' => $r->user()->id, 'due_at' => dari_lokal($d['callback'])]);
        }

        return $this->done('Panggilan disimpan');
    }

    /** Putar rekaman atau pesan suara. Berkas diambil server supaya akunnya tidak terbuka. */
    public function audio(Call $call, string $what)
    {
        abort_unless($this->visible()->whereKey($call->id)->exists(), 403);
        $u = (string) ($what === 'pesan' ? $call->voicemail_url : $call->recording_url);
        abort_if($u === '', 404);
        if (str_starts_with($u, 'lokal:')) {
            return Storage::disk('local')->response(substr($u, 6), null, ['Cache-Control' => 'private, max-age=600']);
        }
        abort_if($call->is_simulated, 404);
        $x = (new TwilioGateway)->recording($u);
        abort_unless($x->ok(), 404, 'Rekaman belum siap.');

        return response($x->body())->header('Content-Type', 'audio/mpeg')->header('Cache-Control', 'private, max-age=600');
    }

    // ------------------------------------------------------------------ papan pantau

    public function board()
    {
        return view('calls.board', ['b' => $this->boardData()]);
    }

    public function boardJson()
    {
        return $this->boardData();
    }

    private function boardData(): array
    {
        $day = now(tz())->startOfDay()->utc();
        $in = Call::where('direction', 'in')->whereNotNull('queue_id')->where('created_at', '>=', $day)->get(['queue_id', 'status', 'answered_at', 'wait_seconds', 'duration']);
        $done = $in->whereIn('status', ['completed', 'no-answer']);
        $ok = $done->where('status', 'completed');
        $busy = CallLeg::with('call.contact')->where('status', 'joined')->whereHas('call', fn ($q) => $q->whereIn('status', Call::LIVE))->get()->keyBy('user_id');

        return [
            'numbers' => ['Menunggu sekarang' => Call::where('status', 'queued')->count(), 'Sedang bicara' => Call::where('status', 'active')->count(), 'Masuk hari ini' => $in->count(), 'Terjawab' => $done->count() ? round(100 * $ok->count() / $done->count()).'%' : '-',
                'Dijawab dalam 20 detik' => $done->count() ? round(100 * $ok->where('wait_seconds', '<=', 20)->count() / $done->count()).'%' : '-', 'Rata-rata menunggu' => $ok->count() ? durasi($ok->avg('wait_seconds')) : '-', 'Rata-rata bicara' => $ok->count() ? durasi($ok->avg('duration')) : '-'],
            'queues' => CallQueue::with('team')->where('is_active', true)->orderBy('name')->get()->map(fn ($q) => ['name' => $q->name, 'team' => $q->team?->name ?? 'Semua petugas', 'waiting' => Call::where('queue_id', $q->id)->where('status', 'queued')->count(), 'free' => Switchboard::free($q)->count(), 'today' => $in->where('queue_id', $q->id)->count(), 'missed' => $in->where('queue_id', $q->id)->where('status', 'no-answer')->count()]),
            'agents' => Tenant::get()->activeUsers()->withPivot('phone_mode', 'phone_seen_at', 'phone_wrap_until')->orderBy('name')->get()->map(function ($u) use ($busy, $day) {
                $p = $u->pivot;
                $on = $p->phone_mode === 'hp' || ($p->phone_mode === 'app' && \App\Services\AppPush::reachable($u->id)) || ($p->phone_mode === 'browser' && $p->phone_seen_at && now()->subSeconds(Switchboard::SEEN)->lt($p->phone_seen_at));
                $legs = CallLeg::where('user_id', $u->id)->where('role', 'agent')->where('joined_at', '>=', $day)->get(['joined_at', 'left_at']);

                return ['name' => $u->name, 'state' => $busy->has($u->id) ? 'Berbicara dengan '.$busy[$u->id]->call->name() : ($on ? ($p->phone_wrap_until && now()->lt($p->phone_wrap_until) ? 'Menulis catatan' : 'Siap') : 'Telepon mati'), 'tone' => $busy->has($u->id) ? 'info' : ($on ? 'good' : 'muted'), 'calls' => $legs->count(), 'talk' => durasi($legs->sum(fn ($l) => $l->joined_at->diffInSeconds($l->left_at ?? now())))];
            }),
            'live' => Call::with('contact', 'user', 'queue')->whereIn('status', Call::LIVE)->where('provider', '!=', 'manual')->latest('id')->limit(50)->get()->map(fn ($c) => ['uuid' => $c->uuid, 'name' => $c->name(), 'status' => Call::STATUSES[$c->status], 'active' => $c->status === 'active' && $c->kind === 'phone', 'queue' => $c->queue?->name, 'agent' => $c->user?->name, 'kind' => $c->kind === 'whatsapp' ? 'WhatsApp' : 'Telepon', 'demo' => $c->is_simulated, 'for' => durasi($c->created_at->diffInSeconds(now()))]),
        ];
    }

    public function report(Request $r)
    {
        $days = in_array($r->integer('hari'), [7, 30, 90], true) ? $r->integer('hari') : 30;
        $rows = Call::with('user', 'queue')->where('created_at', '>=', now()->subDays($days))->get();
        $in = $rows->where('direction', 'in');
        $done = $in->whereIn('status', ['completed', 'no-answer']);
        $ok = $done->where('status', 'completed');
        $hours = collect(range(0, 23))->map(fn ($h) => $in->filter(fn ($c) => (int) $c->created_at->timezone(tz())->format('G') === $h)->count());
        $daily = collect(range(min($days, 30) - 1, 0))->mapWithKeys(fn ($i) => [($d = now(tz())->subDays($i))->format('j/n') => $rows->filter(fn ($c) => $c->created_at->timezone(tz())->isSameDay($d))]);

        return view('calls.report', ['days' => $days, 'in' => $in, 'done' => $done, 'ok' => $ok, 'out' => $rows->where('direction', 'out'), 'hours' => $hours, 'daily' => $daily,
            'agents' => $rows->whereNotNull('user_id')->groupBy('user_id')->map(fn ($g) => ['name' => $g->first()->user?->name ?? '-', 'in' => $g->where('direction', 'in')->where('status', 'completed')->count(), 'out' => $g->where('direction', 'out')->count(), 'talk' => $g->sum('duration'), 'avg' => $g->where('duration', '>', 0)->avg('duration')])->sortByDesc('talk')->values(),
            'outcomes' => $rows->whereNotNull('outcome')->countBy('outcome')->sortDesc()->take(8)]);
    }

    // ------------------------------------------------------------------ pengaturan call center

    public function setup()
    {
        return view('calls.setup', ['menus' => CallMenu::orderBy('id')->get(), 'numbers' => \App\Models\CallNumber::orderBy('number')->get(), 'queues' => CallQueue::with('team')->orderBy('id')->get(), 'targets' => $this->targets(), 'ready' => TwilioGateway::ready(), 'browser' => TwilioGateway::browserReady(),
            'teams' => \App\Models\Team::orderBy('name')->pluck('name', 'id'), 'hook' => CallFlow::entryUrl(), 'entry' => (string) Tenant::setting('voice.entry', '')]);
    }

    private function targets(): array
    {
        $t = ['' => 'Antrean pertama'];
        foreach (CallMenu::orderBy('name')->get() as $m) {
            $t['menu:'.$m->id] = 'Menu suara: '.$m->name;
        }
        foreach (CallQueue::orderBy('name')->get() as $q) {
            $t['queue:'.$q->id] = 'Antrean: '.$q->name;
        }
        foreach (AiAgent::where('is_active', true)->orderBy('name')->get() as $a) {
            $t['ai:'.$a->id] = 'Dijawab AI: '.$a->name;
        }
        foreach ($this->people() as $id => $n) {
            $t['user:'.$id] = 'Petugas: '.$n;
        }

        return $t + ['voicemail' => 'Pesan suara', 'hangup' => 'Tutup telepon'];
    }

    private function target(): \Closure
    {
        $ok = $this->targets();

        return fn ($a, $v, $fail) => isset($ok[(string) $v]) || preg_match('/^number:[\d+ -]{8,20}$/', (string) $v) ? null : $fail('Tujuan tidak dikenali.');
    }

    public function saveMenu(Request $r, ?int $id = null)
    {
        $d = $r->validate(['name' => 'required|max:100', 'greeting' => 'required|max:1000', 'closed_greeting' => 'nullable|max:1000', 'fallback' => ['nullable', $this->target()], 'options' => 'required|array|min:1|max:12', 'options.*.digit' => 'required|distinct|in:0,1,2,3,4,5,6,7,8,9,*,#', 'options.*.label' => 'required|max:80', 'options.*.target' => ['nullable', $this->target()]]);
        ($id ? CallMenu::findOrFail($id) : new CallMenu)->fill(['options' => array_values($d['options'])] + $d)->save();

        return $this->done('Menu suara disimpan');
    }

    public function saveQueue(Request $r, ?int $id = null)
    {
        $d = $r->validate(['name' => 'required|max:100', 'team_id' => ['nullable', $this->own('teams')], 'strategy' => ['required', Rule::in(array_keys(CallQueue::STRATEGIES))], 'ring_seconds' => 'required|integer|min:10|max:60', 'max_wait' => 'required|integer|min:15|max:1800', 'greeting' => 'nullable|max:500', 'overflow' => 'required|in:voicemail,queue,number,hangup', 'overflow_target' => 'nullable|string|max:30', 'is_active' => 'boolean']);
        if ($d['overflow'] === 'queue') {
            abort_unless(CallQueue::whereKey($d['overflow_target'] ?? 0)->exists(), 422, 'Pilih antrean cadangan.');
        }
        if ($d['overflow'] === 'number') {
            abort_unless(Phone::normalize($d['overflow_target'] ?? null), 422, 'Isi nomor cadangan yang benar.');
        }
        ($id ? CallQueue::findOrFail($id) : new CallQueue)->fill($d)->save();

        return $this->done('Antrean disimpan');
    }

    public function saveNumber(Request $r, ?int $id = null)
    {
        $d = $r->validate(['number' => ['required', 'max:60', Rule::unique('call_numbers')->where('workspace_id', Tenant::id())->ignore($id)], 'name' => 'nullable|max:100', 'entry' => ['nullable', $this->target()]]);
        ($id ? \App\Models\CallNumber::findOrFail($id) : new \App\Models\CallNumber)->fill($d)->save();

        return $this->done('Nomor disimpan');
    }

    public function saveEntry(Request $r)
    {
        $d = $r->validate(['entry' => ['nullable', $this->target()], 'wa_queue' => ['nullable', $this->own('call_queues')], 'ai_queue' => ['nullable', $this->own('call_queues')]]);
        Tenant::get()->putSettings(['voice.entry' => $d['entry'] ?? '', 'voice.wa_queue' => $d['wa_queue'] ?? null, 'voice.ai_queue' => $d['ai_queue'] ?? null]);

        return $this->done('Tujuan telepon masuk disimpan');
    }

    public function remove(string $what, int $id)
    {
        $m = ['menu' => CallMenu::class, 'antrean' => CallQueue::class, 'nomor' => \App\Models\CallNumber::class][$what] ?? abort(404);
        $m::findOrFail($id)->delete();

        return $this->done('Dihapus');
    }

    public function sync()
    {
        abort_unless(TwilioGateway::ready(), 422, 'Isi dulu akun Twilio Voice di Pengaturan, bagian Telepon.');
        $n = (new TwilioGateway)->syncNumbers();

        return $this->done($n ? "{$n} nomor disambungkan ke aplikasi ini" : 'Belum ada nomor telepon di akun Twilio ini');
    }

    // ------------------------------------------------------------------ daftar telepon

    public function dialers()
    {
        return view('calls.dialers', ['rows' => Dialer::withCount(['targets', 'targets as done_count' => fn ($q) => $q->whereNotIn('status', ['wait', 'calling'])])->latest('id')->paginate(20), 'segments' => Segment::orderBy('name')->pluck('name', 'id'), 'tags' => Tag::orderBy('name')->pluck('name', 'id'), 'queues' => CallQueue::where('is_active', true)->pluck('name', 'id')]);
    }

    public function storeDialer(Request $r)
    {
        $d = $r->validate(['name' => 'required|max:150', 'type' => 'required|in:agent,blast', 'script' => 'required_if:type,blast|nullable|max:2000', 'queue_id' => ['nullable', $this->own('call_queues')], 'per_minute' => 'nullable|integer|min:1|max:30', 'attempts' => 'nullable|integer|min:1|max:5', 'segment_id' => ['nullable', $this->own('segments')], 'tag_id' => ['nullable', $this->own('tags')]]);
        abort_if($d['type'] === 'blast' && ! izin('campaigns.send'), 403, 'Peran Anda tidak punya izin mengirim broadcast.');
        $q = Contact::whereNotNull('phone')->whereNull('blocked_at')->whereNull('opted_out_at');
        if (! empty($d['segment_id'])) {
            $q = Segment::findOrFail($d['segment_id'])->contactsQuery()->whereNotNull('phone')->whereNull('blocked_at')->whereNull('opted_out_at');
        }
        if (! empty($d['tag_id'])) {
            $q->whereHas('tags', fn ($t) => $t->whereKey($d['tag_id']));
        }
        $ids = $q->limit(5000)->pluck('contacts.id');
        abort_if($ids->isEmpty(), 422, 'Tidak ada kontak yang cocok dan punya nomor.');
        $x = DB::transaction(function () use ($d, $ids, $r) {
            $x = Dialer::create(['name' => $d['name'], 'type' => $d['type'], 'status' => $d['type'] === 'agent' ? 'running' : 'draft', 'script' => $d['script'] ?? null, 'queue_id' => $d['queue_id'] ?? null, 'user_id' => $r->user()->id, 'per_minute' => $d['per_minute'] ?? 5, 'attempts' => $d['attempts'] ?? 2]);
            foreach ($ids->chunk(500) as $part) {
                DB::table('dialer_targets')->insert($part->map(fn ($id) => ['workspace_id' => $x->workspace_id, 'dialer_id' => $x->id, 'contact_id' => $id, 'created_at' => now(), 'updated_at' => now()])->all());
            }

            return $x;
        });

        return redirect()->route('calls.dialer', $x)->with('ok', $ids->count().' kontak masuk ke daftar');
    }

    public function dialer(Dialer $dialer)
    {
        $next = $dialer->targets()->with('contact.tags')->where('status', 'wait')->where(fn ($q) => $q->whereNull('next_at')->orWhere('next_at', '<=', now()))->orderBy('tries')->orderBy('id')->first();

        return view('calls.dialer', ['d' => $dialer->load('queue'), 'rows' => $dialer->targets()->with('contact', 'call')->orderByDesc('updated_at')->paginate(40), 'next' => $next, 'counts' => $dialer->targets()->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status'),
            'last' => Call::where('dialer_id', $dialer->id)->where('user_id', auth()->id())->whereNull('outcome')->whereNotIn('status', Call::LIVE)->latest('id')->first(), 'real' => TwilioGateway::ready()]);
    }

    public function dialerAct(Request $r, Dialer $dialer)
    {
        $d = $r->validate(['do' => 'required|in:start,pause,delete,skip', 'target' => 'nullable|integer']);
        if ($d['do'] === 'delete') {
            $dialer->delete();

            return redirect()->route('calls.dialers')->with('ok', 'Daftar telepon dihapus');
        }
        if ($d['do'] === 'skip') {
            DialerTarget::where('dialer_id', $dialer->id)->findOrFail($d['target'] ?? 0)->update(['next_at' => now()->addHours(2)]);

            return back();
        }
        abort_if($d['do'] === 'start' && $dialer->type === 'blast' && ! izin('campaigns.send'), 403);
        abort_if($d['do'] === 'start' && $dialer->type === 'blast' && ! TwilioGateway::ready() && ! Tenant::get()->is_demo, 422, 'Isi dulu akun Twilio Voice di Pengaturan, bagian Telepon.');
        $dialer->update(['status' => $d['do'] === 'start' ? 'running' : 'paused']);

        return $this->done($d['do'] === 'start' ? 'Dimulai. Telepon keluar bertahap tiap menit.' : 'Dijeda');
    }
}
