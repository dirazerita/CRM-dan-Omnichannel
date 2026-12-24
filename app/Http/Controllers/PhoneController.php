<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\CallLeg;
use App\Models\CallQueue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Omni\Outbound;
use App\Support\Phone;
use App\Support\Tenant;
use App\Voice\CallFlow;
use App\Voice\Switchboard;
use App\Voice\TwilioGateway;
use App\Voice\WhatsAppCalls;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Telepon di layar petugas: dering, angkat, tahan, alihkan, tutup. Juga telepon latihan. */
class PhoneController extends Controller
{
    /** Keadaan telepon milik saya. Dipanggil tiap beberapa detik selama telepon dinyalakan. */
    public function state(Request $r)
    {
        $u = $r->user();
        $m = $this->me($u->id);
        $this->mine($u->id)->update(['phone_seen_at' => now()]);
        foreach (Call::where('status', 'queued')->limit(20)->get() as $c) {
            Switchboard::tick($c);
        }
        $ringing = CallLeg::with('call.contact', 'call.queue')->where('user_id', $u->id)->where('status', 'ringing')->whereHas('call', fn ($q) => $q->whereIn('status', Call::LIVE))->get();
        $ringing->filter(fn ($l) => $l->call->direction === 'out')->each(fn ($l) => Switchboard::tick($l->call));
        $cur = Switchboard::current($u->id);
        // Dering untuk aplikasi HP diangkat di layar teleponnya. Di web biasa cukup diberi tahu.
        $via = fn ($v) => $v === 'app' ? ($this->inApp($r) ? 'browser' : 'hp') : $v;
        $wrap = $m->phone_wrap_until && now()->lt($m->phone_wrap_until) ? (int) now()->diffInSeconds($m->phone_wrap_until) : 0;

        return ['mode' => $m->phone_mode, 'wrap' => $wrap, 'ringing' => $ringing->map(fn ($l) => ['leg' => $l->id, 'via' => $via($l->via), 'out' => $l->call->direction === 'out', 'offer' => $l->call->kind === 'whatsapp' ? $l->call->offer : null] + $this->shape($l->call))->values(),
            'current' => $cur ? ['leg' => $cur->id, 'role' => $cur->role, 'mode' => $cur->mode, 'via' => $via($cur->via), 'answer' => $cur->call->direction === 'out' ? $cur->call->answer : null,
                'others' => $cur->call->legs()->where('id', '!=', $cur->id)->whereIn('status', ['ringing', 'joined'])->get()->map(fn ($l) => ['name' => $l->label, 'status' => $l->status, 'role' => $l->role])] + $this->shape($cur->call) : null,
            'waiting' => Call::where('status', 'queued')->count(),
        ];
    }

    // ------------------------------------------------------------------ layar telepon di aplikasi HP

    /** Alamat sekali pakai untuk membuka layar telepon di dalam aplikasi HP. */
    public function appLink(Request $r)
    {
        $t = \App\Models\ApiToken::where('token_hash', hash('sha256', (string) $r->bearerToken()))->firstOrFail();
        Cache::put('telepon-aplikasi:'.($code = \Illuminate\Support\Str::random(48)), ['u' => $t->user_id, 'w' => $t->workspace_id], 60);

        return ['url' => route('phone.enter', $code)];
    }

    public function enter(Request $r, string $code)
    {
        $x = Cache::pull('telepon-aplikasi:'.$code);
        abort_unless($x, 410, 'Tautan ini sudah dipakai atau lewat waktu. Buka lagi dari aplikasi.');
        $r->session()->flush();
        auth()->loginUsingId($x['u']);
        $r->session()->regenerate();
        // Sesi ini hanya untuk layar telepon di satu bisnis, lihat SetWorkspace.
        $r->session()->put(['sso_ws' => $x['w'], 'phone_only' => true]);

        return redirect()->route('phone.app', array_filter($r->only('angkat', 'kontak', 'chat', 'nomor')));
    }

    public function app(Request $r)
    {
        if (! $this->inApp($r)) {
            return redirect()->route('calls.index');
        }
        $c = Contact::find($r->integer('kontak'));

        return view('calls.app', ['call' => $c?->phone ? ['contact_id' => $c->id, 'name' => $c->name] : ($r->filled('nomor') ? ['phone' => Phone::normalize($r->query('nomor')), 'name' => Phone::pretty(Phone::normalize($r->query('nomor')))] : null), 'wa' => $r->integer('chat') ?: null, 'pick' => $r->integer('angkat') ?: null]);
    }

    /** Layar telepon di aplikasi sudah siap menerima suara. */
    public function ready(Request $r)
    {
        return ['n' => Switchboard::appReady($r->user())];
    }

    private function inApp(Request $r): bool
    {
        return $r->hasSession() && (bool) $r->session()->get('phone_only');
    }

    private function mine(int $userId)
    {
        return DB::table('workspace_user')->where('workspace_id', Tenant::id())->where('user_id', $userId);
    }

    private function me(int $userId): object
    {
        return $this->mine($userId)->first();
    }

    private function shape(Call $c): array
    {
        return ['uuid' => $c->uuid, 'name' => $c->name(), 'phone' => Phone::shown($c->phone), 'kind' => $c->kind, 'status' => $c->status, 'direction' => $c->direction, 'queue' => $c->queue?->name, 'hold' => $c->on_hold, 'demo' => $c->is_simulated,
            'contact' => $c->contact_id ? route('contacts.show', $c->contact_id) : null, 'chat' => $c->conversation_id ? route('inbox', ['c' => $c->conversation_id]) : null, 'since' => $c->answered_at?->timestamp, 'summary' => $c->summary, 'path' => collect($c->path)->pluck('text')->take(-4)->values()];
    }

    public function mode(Request $r)
    {
        $d = $r->validate(['mode' => 'required|in:off,browser,hp,app']);
        abort_if($d['mode'] === 'app' && ! $this->inApp($r) && ! \App\Services\AppPush::reachable($r->user()->id), 422, 'Notifikasi seketika belum aktif di HP Anda. Pemilik server perlu mengaturnya dulu, lalu buka lagi aplikasi ini.');
        abort_if($d['mode'] === 'hp' && ! Phone::normalize($r->user()->phone), 422, 'Isi nomor HP Anda di Profil dulu.');
        $this->mine($r->user()->id)->update(['phone_mode' => $d['mode'], 'phone_seen_at' => now(), 'phone_wrap_until' => null]);

        return ['mode' => $d['mode'], 'token' => in_array($d['mode'], ['browser', 'app'], true) && TwilioGateway::browserReady() ? TwilioGateway::token($r->user()) : null];
    }

    public function token(Request $r)
    {
        abort_unless(TwilioGateway::browserReady(), 422, 'API key Twilio belum diisi.');

        return ['token' => TwilioGateway::token($r->user())];
    }

    public function dial(Request $r)
    {
        $d = $r->validate(['contact_id' => ['nullable', $this->own('contacts')], 'phone' => 'nullable|string|max:30', 'conversation_id' => ['nullable', $this->own('conversations')], 'offer' => 'nullable|string|max:40000', 'target_id' => ['nullable', $this->own('dialer_targets')], 'demo' => 'boolean']);
        if (! empty($d['conversation_id'])) {
            $conv = Conversation::visibleTo($r->user())->with('channel', 'contact', 'identity')->findOrFail($d['conversation_id']);
            abort_unless($d['offer'] ?? null, 422, 'Izinkan mikrofon di browser dulu.');

            return $this->shape(WhatsAppCalls::outgoing($r->user(), $conv, $d['offer']));
        }
        $k = Contact::find($d['contact_id'] ?? 0);
        $phone = $k?->phone ?? Phone::normalize($d['phone'] ?? null);
        abort_unless($phone, 422, $k ? 'Kontak ini belum punya nomor.' : 'Nomor tidak dikenali.');
        $k ??= Contact::where('phone', $phone)->first();
        // Ruang demo tanpa akun Twilio selalu memakai telepon latihan.
        $sim = ($d['demo'] ?? false) || (Tenant::get()->is_demo && ! TwilioGateway::ready());
        $t = isset($d['target_id']) ? \App\Models\DialerTarget::findOrFail($d['target_id']) : null;
        abort_if($t && $t->status === 'stop', 422, 'Kontak ini tidak mau ditelepon.');
        $c = Switchboard::outgoing($r->user(), $phone, $k, $sim, $t ? ['dialer_id' => $t->dialer_id] : [], $this->inApp($r));
        $t?->update(['status' => 'calling', 'call_id' => $c->id, 'user_id' => $r->user()->id, 'tries' => $t->tries + 1]);

        return $this->shape($c);
    }

    private function leg(Request $r, int $id): CallLeg
    {
        return CallLeg::with('call')->where('user_id', $r->user()->id)->findOrFail($id);
    }

    public function answer(Request $r, int $leg)
    {
        $l = $this->leg($r, $leg);
        $d = $r->validate(['sdp' => 'nullable|string|max:40000']);
        // Telepon Twilio di browser diangkat lewat sambungan suaranya, bukan lewat sini.
        abort_if($l->call->provider === 'twilio', 422, 'Angkat lewat tombol telepon di browser.');
        abort_unless(Switchboard::claim($l, $d['sdp'] ?? null), 422, 'Telepon ini sudah diterima petugas lain atau sudah ditutup.');

        return ['ok' => true];
    }

    public function decline(Request $r, int $leg)
    {
        Switchboard::decline($this->leg($r, $leg));

        return ['ok' => true];
    }

    private function speaking(Request $r): CallLeg
    {
        return Switchboard::current($r->user()->id) ?? abort(422, 'Anda sedang tidak menelepon.');
    }

    public function leave(Request $r)
    {
        Switchboard::leave($this->speaking($r));

        return ['ok' => true];
    }

    public function hold(Request $r)
    {
        Switchboard::hold($this->speaking($r)->call, $r->boolean('on'));

        return ['ok' => true];
    }

    /** Tujuan alih: petugas yang bebas dan antrean. */
    public function targets(Request $r)
    {
        return ['users' => Switchboard::free(null)->where('id', '!=', $r->user()->id)->map(fn ($u) => ['id' => 'user:'.$u->id, 'name' => $u->name])->values(), 'queues' => CallQueue::where('is_active', true)->orderBy('name')->get()->map(fn ($q) => ['id' => 'queue:'.$q->id, 'name' => $q->name])];
    }

    public function transfer(Request $r)
    {
        $d = $r->validate(['target' => 'required|string|max:60', 'warm' => 'boolean']);
        $l = $this->speaking($r);
        abort_if($l->role === 'supervisor', 422, 'Anda hanya memantau telepon ini.');

        return ['text' => Switchboard::transfer($l->call, $l, $d['target'], (bool) ($d['warm'] ?? false))];
    }

    public function monitor(Request $r, string $uuid)
    {
        $d = $r->validate(['mode' => 'required|in:listen,whisper,talk']);
        Switchboard::monitor(Call::where('uuid', $uuid)->firstOrFail(), $r->user(), $d['mode']);

        return $this->done('Anda masuk ke telepon ini');
    }

    /** Hasil singkat yang diisi di jendela telepon. */
    public function result(Request $r, string $uuid)
    {
        $d = $r->validate(['outcome' => 'nullable|string|max:100', 'note' => 'nullable|string|max:3000']);
        $c = Call::where('uuid', $uuid)->where(fn ($q) => $q->where('user_id', $r->user()->id)->orWhereHas('legs', fn ($l) => $l->where('user_id', $r->user()->id)))->firstOrFail();
        $c->update(array_filter($d));

        return ['id' => $c->id];
    }

    /** Minta izin menelepon lewat WhatsApp. */
    public function permission(Request $r, int $conversation)
    {
        $c = Conversation::visibleTo($r->user())->with('channel', 'contact', 'identity')->findOrFail($conversation);
        abort_unless($c->channel->type === 'whatsapp', 422, 'Hanya untuk kanal WhatsApp resmi.');
        Outbound::send($c, ['body' => 'Boleh kami menelepon lewat WhatsApp supaya lebih cepat?', 'payload' => ['ask_call' => true]], ['user_id' => $r->user()->id]);

        return $this->done('Permintaan izin dikirim');
    }

    /** Simpan rekaman panggilan WhatsApp yang dibuat di browser petugas. */
    public function record(Request $r, string $uuid)
    {
        $c = Call::where('uuid', $uuid)->where('user_id', $r->user()->id)->where('kind', 'whatsapp')->firstOrFail();
        $r->validate(['file' => 'required|file|max:30720|mimetypes:audio/webm,video/webm,audio/ogg,audio/mp4']);
        $path = $r->file('file')->store('rekaman/'.$c->workspace_id, 'local');
        $c->update(['recording_url' => 'lokal:'.$path]);

        return ['ok' => true];
    }

    // ------------------------------------------------------------------ telepon latihan

    public function simulator()
    {
        return view('calls.simulator', ['contacts' => Contact::whereNotNull('phone')->orderBy('name')->limit(300)->get(['id', 'name', 'phone'])->mapWithKeys(fn ($c) => [$c->phone => $c->name]), 'channels' => Channel::where('type', 'whatsapp')->where('is_demo', true)->pluck('name', 'id'), 'numbers' => \App\Models\CallNumber::where('is_active', true)->pluck('name', 'number')]);
    }

    public function step(Request $r, string $step, ?string $call = null, ?int $leg = null)
    {
        abort_if(in_array($step, ['jawab', 'terima', 'kaki'], true), 404);
        // Nomor panggilan latihan ditentukan di sini, supaya tidak bisa menunjuk telepon sungguhan.
        $in = $step === 'masuk' ? ['From' => (string) $r->input('From'), 'To' => (string) $r->input('To'), 'CallSid' => 'SIM'.\Illuminate\Support\Str::random(16)] : $r->all();

        return response(CallFlow::handle($step, $call, $leg, $in, true))->header('Content-Type', 'text/xml')->header('X-Telepon', $step === 'masuk' ? (string) Call::where('external_id', $in['CallSid'])->value('uuid') : (string) $call);
    }

    /** Sisi pelanggan pada telepon latihan. */
    public function peek(Request $r)
    {
        Cache::put('telepon-latihan:'.Tenant::id(), 1, 12);
        $c = Call::where('is_simulated', true)->where('uuid', (string) $r->query('call'))->first()
            ?? Call::where('is_simulated', true)->where('direction', 'out')->where('status', 'ringing')->whereNull('dialer_id')->latest('id')->first();
        if (! $c) {
            return ['call' => null];
        }
        $c->isLive() && Switchboard::tick($c);
        $c->refresh();

        return ['call' => $this->shape($c) + ['live' => $c->isLive(), 'agent' => $c->legs()->where('status', 'joined')->where('role', '!=', 'supervisor')->pluck('label')->implode(', '), 'step' => ($s = Cache::pull('telepon-langkah:'.$c->uuid)) ? CallFlow::url($c, $s) : null, 'answer' => $c->direction === 'in' ? $c->answer : null, 'offer' => $c->direction === 'out' ? $c->offer : null]];
    }

    public function whatsapp(Request $r)
    {
        $d = $r->validate(['from' => 'required|string|max:30', 'channel_id' => ['required', $this->own('channels')], 'offer' => 'nullable|string|max:40000']);
        $ch = Channel::where('is_demo', true)->where('type', 'whatsapp')->findOrFail($d['channel_id']);
        $id = 'SIM'.\Illuminate\Support\Str::random(16);
        WhatsAppCalls::event($ch, ['calls' => [['id' => $id, 'from' => Phone::normalize($d['from']), 'event' => 'connect', 'direction' => 'USER_INITIATED', 'session' => ['sdp_type' => 'offer', 'sdp' => $d['offer'] ?? 'latihan']]]]);

        return ['call' => Call::where('external_id', $id)->value('uuid')];
    }

    public function customer(Request $r, string $uuid)
    {
        $d = $r->validate(['do' => 'required|in:answer,hangup', 'answer' => 'nullable|string|max:40000']);
        $c = Call::where('is_simulated', true)->where('uuid', $uuid)->firstOrFail();
        if ($d['do'] === 'answer') {
            ! empty($d['answer']) && $c->update(['answer' => $d['answer']]);
            Switchboard::customerAnswered($c);
        } else {
            $c->isLive() && Switchboard::finish($c);
        }

        return ['ok' => true];
    }
}
