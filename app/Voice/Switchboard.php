<?php

namespace App\Voice;

use App\Models\Call;
use App\Models\CallLeg;
use App\Models\CallQueue;
use App\Models\Contact;
use App\Models\Dialer;
use App\Models\DialerTarget;
use App\Models\Task;
use App\Models\User;
use App\Omni\Outbound;
use App\Services\AppPush;
use App\Services\EventBus;
use App\Services\Notifier;
use App\Services\Router;
use App\Services\Timelines;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Pengatur telepon: antrean, siapa yang berdering, tahan, alihkan, pantau, dan penutup. */
class Switchboard
{
    /** Browser yang tidak terdengar kabarnya selama ini dianggap tertutup. */
    public const SEEN = 25;

    public static function gateway(Call $c): Gateway
    {
        return match (true) {
            $c->is_simulated => new DemoGateway,
            $c->kind === 'whatsapp' => new WhatsAppGateway,
            default => new TwilioGateway,
        };
    }

    private static function locked(Call $c, \Closure $fn): mixed
    {
        return Cache::lock('telepon:'.$c->id, 20)->block(8, $fn);
    }

    // ------------------------------------------------------------------ antrean

    public static function enqueue(Call $c, CallQueue $q): void
    {
        $c->update(['queue_id' => $q->id, 'status' => 'queued', 'queued_at' => now()]);
        $c->setRelation('queue', $q);
        $c->step('Masuk antrean '.$q->name);
        self::dispatch($c);
    }

    public static function ringUser(Call $c, int $userId): void
    {
        $u = Tenant::get()->activeUsers()->where('users.id', $userId)->first();
        $c->update(['status' => 'queued', 'queued_at' => now(), 'queue_id' => null, 'user_id' => $u?->id]);
        $c->step('Langsung ke '.($u?->name ?? 'petugas'));
        $u && self::ring($c, collect([$u]));
    }

    /** Petugas yang bisa menerima telepon sekarang. */
    public static function free(?CallQueue $q, bool $browserOnly = false, array $except = []): Collection
    {
        $ids = $q?->team_id ? DB::table('team_user')->where('team_id', $q->team_id)->pluck('user_id') : null;
        $busy = CallLeg::whereIn('status', ['ringing', 'joined'])->whereNotNull('user_id')->whereHas('call', fn ($x) => $x->whereIn('status', Call::LIVE))->pluck('user_id');

        return Tenant::get()->activeUsers()->withPivot('phone_mode', 'phone_seen_at', 'phone_wrap_until')->when($ids, fn ($x) => $x->whereIn('users.id', $ids))->whereNotIn('users.id', $busy->merge($except))->get()
            ->filter(function ($u) use ($browserOnly) {
                $p = $u->pivot;
                if ($p->phone_wrap_until && now()->lt($p->phone_wrap_until)) {
                    return false;
                }

                $here = $p->phone_seen_at && now()->subSeconds(self::SEEN)->lt($p->phone_seen_at);

                return ($p->phone_mode === 'browser' && $here) || ($p->phone_mode === 'app' && ($here || AppPush::reachable($u->id))) || (! $browserOnly && $p->phone_mode === 'hp' && $u->phone);
            })->values();
    }

    /** Deringkan petugas berikutnya sesuai cara pembagian antrean. */
    public static function dispatch(Call $c): void
    {
        if ($c->status !== 'queued' || $c->legs()->where('status', 'ringing')->exists()) {
            return;
        }
        $skip = $c->legs()->whereIn('status', ['missed', 'declined'])->where('updated_at', '>', now()->subSeconds(30))->pluck('user_id')->all();
        $free = self::free($c->queue, $c->kind === 'whatsapp', $skip);
        if ($free->isEmpty()) {
            return;
        }
        $today = now(tz())->startOfDay()->utc();
        $pick = match ($c->queue?->strategy) {
            'all' => $free,
            'fewest' => $free->sortBy(fn ($u) => CallLeg::where('user_id', $u->id)->whereNotNull('joined_at')->where('joined_at', '>=', $today)->count())->take(1),
            default => $free->sortBy(fn ($u) => (string) CallLeg::where('user_id', $u->id)->max('left_at'))->take(1),
        };
        // Orang yang memegang pelanggan ini didahulukan bila sedang bebas.
        if ($c->queue?->strategy !== 'all' && $c->contact?->owner_id && ($own = $free->firstWhere('id', $c->contact->owner_id))) {
            $pick = collect([$own]);
        }
        self::ring($c, $pick);
    }

    private static function ring(Call $c, Collection $users): void
    {
        foreach ($users as $u) {
            $leg = $c->legs()->create(['workspace_id' => $c->workspace_id, 'user_id' => $u->id, 'label' => $u->name, 'via' => in_array($u->pivot->phone_mode, ['hp', 'app'], true) ? $u->pivot->phone_mode : 'browser', 'address' => $u->phone]);
            try {
                $leg->update(['external_id' => self::gateway($c)->ring($c, $leg)]);
            } catch (\Throwable $e) {
                report($e);
                $leg->update(['status' => 'missed']);

                continue;
            }
            $leg->via === 'browser' && Notifier::push([$u->id], 'Telepon masuk', $c->name(), route('calls.index'));
            $leg->via === 'app' && AppPush::send([$u->id], ['kind' => 'telepon', 'title' => $c->kind === 'whatsapp' ? 'Panggilan WhatsApp masuk' : 'Telepon masuk', 'body' => $c->name(), 'leg' => $leg->id]);
        }
    }

    /** Dipanggil berkala: lepas dering yang lewat waktu, cari petugas lain, atau pindahkan bila terlalu lama. */
    public static function tick(Call $c): void
    {
        self::locked($c, function () use ($c) {
            $c->refresh();
            if (! $c->isLive()) {
                return;
            }
            $q = $c->queue;
            foreach ($c->legs()->where('status', 'ringing')->where('role', 'agent')->where('created_at', '<', now()->subSeconds($c->direction === 'out' ? 45 : ($q->ring_seconds ?? 25)))->get() as $leg) {
                self::gateway($c)->drop($leg);
                $leg->update(['status' => 'missed', 'left_at' => now()]);
                if ($c->direction === 'out' && ! $c->answered_at) {
                    self::finish($c, 'Telepon petugas tidak diangkat');

                    return;
                }
            }
            if ($c->status !== 'queued') {
                return;
            }
            $limit = $c->kind === 'whatsapp' ? 45 : ($q->max_wait ?? 25);
            if ($c->queued_at && $c->queued_at->lt(now()->subSeconds($limit))) {
                self::overflow($c);

                return;
            }
            $q && self::dispatch($c);
        });
    }

    private static function overflow(Call $c): void
    {
        self::dropRinging($c);
        $c->step('Tidak ada petugas yang mengangkat');
        if ($c->kind === 'whatsapp') {
            self::gateway($c)->hangup($c);
            self::finish($c);

            return;
        }
        $q = $c->queue;
        if ($q?->overflow === 'queue' && ($next = CallQueue::where('is_active', true)->find($q->overflow_target)) && $next->id !== $q->id && ! collect($c->path)->contains(fn ($p) => $p['text'] === 'Masuk antrean '.$next->name)) {
            self::enqueue($c, $next);

            return;
        }
        if ($q?->overflow === 'number' && $q->overflow_target) {
            $c->update(['status' => 'ringing']);
            $c->step('Diteruskan ke '.Phone::pretty(Phone::normalize($q->overflow_target)));
            self::addExternal($c, $q->overflow_target);

            return;
        }
        if ($q?->overflow === 'hangup') {
            self::gateway($c)->hangup($c);
            self::finish($c);

            return;
        }
        $c->update(['status' => 'voicemail']);
        self::gateway($c)->send($c, 'pesan');
    }

    private static function dropRinging(Call $c, ?int $except = null, string $status = 'cancelled'): void
    {
        foreach ($c->legs()->where('status', 'ringing')->when($except, fn ($q) => $q->where('id', '!=', $except))->get() as $l) {
            $l->update(['status' => $status, 'left_at' => now()]);
            try {
                self::gateway($c)->drop($l);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    // ------------------------------------------------------------------ petugas

    /** Petugas mengangkat. Hanya yang pertama yang mendapat teleponnya. */
    public static function claim(CallLeg $leg, ?string $sdp = null): bool
    {
        $c = $leg->call;

        return (bool) self::locked($c, function () use ($leg, $c, $sdp) {
            $leg->refresh();
            $c->refresh();
            if ($leg->status !== 'ringing' || ! $c->isLive()) {
                return false;
            }
            if ($leg->role === 'supervisor') {
                return $leg->update(['status' => 'joined', 'joined_at' => now()]);
            }
            if ($c->kind === 'whatsapp' && $c->direction === 'in' && ! $c->answered_at) {
                abort_unless($sdp, 422, 'Mikrofon belum siap. Izinkan mikrofon di browser.');
                $c->update(['answer' => $sdp]);
                self::gateway($c) instanceof WhatsAppGateway && (new WhatsAppGateway)->accept($c, $sdp);
            }
            $leg->update(['status' => 'joined', 'joined_at' => now()]);
            $first = ! $c->answered_at;
            if ($c->direction === 'out' && $first) {
                // Petugas sudah di ruang bicara, sekarang giliran nomor pelanggan.
                if (! $c->external_id) {
                    $c->update(['status' => 'ringing', 'external_id' => self::gateway($c)->dialCustomer($c)]);
                    $c->step('Menelepon '.$c->name());
                }

                return true;
            }
            self::dropRinging($c, $leg->id);
            $c->update(['status' => 'active', 'answered_at' => $c->answered_at ?? now(), 'user_id' => $leg->user_id ?? $c->user_id, 'on_hold' => false, 'wait_seconds' => $c->queued_at ? (int) $c->queued_at->diffInSeconds(now()) : $c->wait_seconds]);
            $c->step('Diterima '.($leg->label ?? 'petugas'));

            return true;
        });
    }

    public static function decline(CallLeg $leg): void
    {
        if ($leg->status === 'ringing') {
            $leg->update(['status' => 'declined', 'left_at' => now()]);
            $c = $leg->call;
            self::gateway($c)->drop($leg);
            if ($c->direction === 'out' && ! $c->answered_at) {
                self::gateway($c)->hangup($c);
                self::finish($c);
            } else {
                self::tick($c);
            }
        }
    }

    public static function legEnded(CallLeg $leg, string $status = 'completed'): void
    {
        $c = $leg->call;
        if ($leg->status === 'ringing') {
            $leg->update(['status' => 'missed', 'left_at' => now()]);
            if ($c->direction === 'out' && ! $c->answered_at && $c->isLive()) {
                self::finish($c, 'Telepon petugas tidak diangkat');
            } elseif ($leg->role === 'external' && $c->isLive() && ! $c->legs()->whereIn('status', ['joined', 'ringing'])->exists()) {
                $c->update(['status' => 'voicemail']);
                self::gateway($c)->send($c, 'pesan');
            } else {
                self::tick($c);
            }

            return;
        }
        if ($leg->status !== 'joined') {
            return;
        }
        $leg->update(['status' => 'left', 'left_at' => now()]);
        self::wrap($leg);
        if ($leg->role !== 'supervisor' && $c->isLive() && ! $c->legs()->whereIn('status', ['joined', 'ringing'])->where('role', '!=', 'supervisor')->exists()) {
            self::gateway($c)->hangup($c);
            self::finish($c);
        }
    }

    private static function wrap(CallLeg $leg): void
    {
        if ($leg->user_id && $leg->role === 'agent' && ($s = (int) Tenant::setting('voice.wrap_seconds', 15)) > 0) {
            DB::table('workspace_user')->where('workspace_id', $leg->workspace_id)->where('user_id', $leg->user_id)->update(['phone_wrap_until' => now()->addSeconds($s)]);
        }
    }

    // ------------------------------------------------------------------ telepon keluar

    /** Aplikasi HP baru mendaftar ke Twilio setelah layar teleponnya terbuka, jadi deringnya disambung di sini. */
    public static function appReady(User $u): int
    {
        $n = 0;
        foreach (CallLeg::with('call')->where('user_id', $u->id)->where('via', 'app')->where('status', 'ringing')->whereNull('external_id')->get() as $l) {
            if ($l->call->provider === 'twilio' && $l->call->isLive() && CallLeg::whereKey($l->id)->whereNull('external_id')->update(['external_id' => 'menyambung'])) {
                $l->update(['external_id' => (new TwilioGateway)->ring($l->call, $l, true)]);
                $n++;
            }
        }

        return $n;
    }

    public static function outgoing(User $u, string $phone, ?Contact $contact, bool $simulated, array $extra = [], bool $app = false): Call
    {
        abort_if($contact?->blocked_at, 422, 'Kontak ini diblokir.');
        self::assertFree($u);
        $m = DB::table('workspace_user')->where('workspace_id', Tenant::id())->where('user_id', $u->id)->first();
        // Tanpa nomor HP, telepon dari aplikasi tetap bisa lewat layar telepon di aplikasi.
        $via = $app || $m->phone_mode === 'browser' || $simulated ? 'browser' : 'hp';
        if (! $simulated) {
            abort_unless(TwilioGateway::ready(), 422, 'Isi dulu akun Twilio Voice di Pengaturan, bagian Telepon.');
            abort_if($via === 'browser' && ! TwilioGateway::browserReady(), 422, 'Isi API key Twilio di Pengaturan, bagian Telepon, atau pilih menerima lewat HP.');
            abort_if($via === 'hp' && ! Phone::normalize($u->phone), 422, 'Isi nomor HP Anda di Profil. HP Anda berdering lebih dulu, lalu disambungkan.');
        }
        $c = Call::create($extra + ['direction' => 'out', 'provider' => $simulated ? 'demo' : 'twilio', 'kind' => 'phone', 'contact_id' => $contact?->id, 'phone' => $phone, 'user_id' => $u->id, 'status' => 'ringing', 'is_simulated' => $simulated]);
        $leg = $c->legs()->create(['workspace_id' => $c->workspace_id, 'user_id' => $u->id, 'label' => $u->name, 'via' => $via, 'address' => $u->phone]);
        try {
            $leg->update(['external_id' => self::gateway($c)->ring($c, $leg)]);
        } catch (\Throwable $e) {
            $leg->update(['status' => 'missed']);
            $c->update(['status' => 'failed', 'ended_at' => now()]);
            throw $e;
        }
        if ($simulated) {
            self::claim($leg);
        }

        return $c->fresh();
    }

    public static function assertFree(User $u): void
    {
        abort_if(self::current($u->id), 422, 'Anda masih di telepon lain.');
    }

    public static function customerAnswered(Call $c): void
    {
        if ($c->isLive() && ! $c->answered_at) {
            $c->update(['status' => 'active', 'answered_at' => now()]);
            $c->step('Diangkat pelanggan');
        }
    }

    // ------------------------------------------------------------------ kendali saat bicara

    public static function current(int $userId): ?CallLeg
    {
        return CallLeg::with('call.contact', 'call.queue')->where('user_id', $userId)->where('status', 'joined')->whereHas('call', fn ($q) => $q->whereIn('status', Call::LIVE))->latest('id')->first();
    }

    public static function hold(Call $c, bool $on): void
    {
        abort_if($c->kind === 'whatsapp' && ! $c->is_simulated, 422, 'Panggilan WhatsApp belum bisa ditahan. Gunakan tombol bisukan.');
        self::gateway($c)->hold($c, $on);
        $c->update(['on_hold' => $on]);
        $c->step($on ? 'Ditahan' : 'Dilanjutkan');
    }

    /** Alihkan. Hangat berarti petugas lama tetap di telepon sampai ia menutup sendiri. */
    public static function transfer(Call $c, CallLeg $from, string $target, bool $warm): string
    {
        abort_if($c->kind === 'whatsapp', 422, 'Panggilan WhatsApp tidak bisa dialihkan, karena suaranya langsung antara browser Anda dan pelanggan.');
        [$kind, $id] = array_pad(explode(':', $target, 2), 2, '');
        if ($kind === 'queue') {
            $q = CallQueue::where('is_active', true)->findOrFail($id);
            $from->update(['status' => 'left', 'left_at' => now()]);
            self::wrap($from);
            self::gateway($c)->send($c, 'antre');
            self::gateway($c)->drop($from);
            $c->update(['on_hold' => false]);
            self::enqueue($c, $q);

            return 'Dialihkan ke antrean '.$q->name;
        }
        if ($kind === 'user') {
            $u = self::free(null)->firstWhere('id', (int) $id);
            abort_unless($u, 422, 'Petugas itu sedang tidak bisa menerima telepon.');
            self::ring($c, collect([$u]));
            $name = $u->name;
        } else {
            $p = Phone::normalize($id);
            abort_unless($p, 422, 'Nomor tujuan tidak dikenali.');
            self::addExternal($c, $p);
            $name = Phone::pretty($p);
        }
        $c->step(($warm ? 'Mengajak ' : 'Dialihkan ke ').$name);
        if (! $warm) {
            $from->update(['status' => 'left', 'left_at' => now()]);
            self::wrap($from);
            self::gateway($c)->drop($from);
        }

        return $warm ? $name.' sedang ditelepon. Tutup telepon Anda setelah mereka bicara.' : 'Dialihkan ke '.$name;
    }

    public static function addExternal(Call $c, string $phone): CallLeg
    {
        $p = (string) Phone::normalize($phone);
        $leg = $c->legs()->create(['workspace_id' => $c->workspace_id, 'role' => 'external', 'via' => 'phone', 'label' => Phone::pretty($p), 'address' => $p]);
        $leg->update(['external_id' => self::gateway($c)->ring($c, $leg)]);

        return $leg;
    }

    /** Atasan mendengarkan, membisiki petugas, atau ikut bicara. */
    public static function monitor(Call $c, User $u, string $mode): void
    {
        abort_unless($c->status === 'active', 422, 'Telepon ini tidak sedang berlangsung.');
        abort_if($c->kind === 'whatsapp', 422, 'Panggilan WhatsApp tidak bisa dipantau, karena suaranya langsung antara browser petugas dan pelanggan.');
        self::assertFree($u);
        $m = DB::table('workspace_user')->where('workspace_id', Tenant::id())->where('user_id', $u->id)->first();
        $leg = $c->legs()->create(['workspace_id' => $c->workspace_id, 'user_id' => $u->id, 'role' => 'supervisor', 'mode' => $mode, 'label' => $u->name, 'via' => $m->phone_mode === 'hp' && ! $c->is_simulated ? 'hp' : 'browser', 'address' => $u->phone]);
        $leg->update(['external_id' => self::gateway($c)->ring($c, $leg)]);
        $c->is_simulated && self::claim($leg);
        $c->step($u->name.' '.['listen' => 'mendengarkan', 'whisper' => 'membisiki petugas', 'talk' => 'ikut bicara'][$mode]);
    }

    /** Petugas menutup telepon. Bila masih ada orang lain di sisi bisnis, teleponnya jalan terus. */
    public static function leave(CallLeg $leg): void
    {
        $c = $leg->call;
        if ($leg->status === 'joined') {
            $others = $c->legs()->where('id', '!=', $leg->id)->whereIn('status', ['joined', 'ringing'])->where('role', '!=', 'supervisor')->exists();
            $leg->update(['status' => 'left', 'left_at' => now()]);
            self::wrap($leg);
            if ($leg->role === 'supervisor' || $others) {
                self::gateway($c)->drop($leg);

                return;
            }
            self::gateway($c)->hangup($c);
            self::gateway($c)->drop($leg);
            self::finish($c);
        }
    }

    // ------------------------------------------------------------------ penutup

    public static function finish(Call $c, ?string $outcome = null): void
    {
        $done = self::closing($c, $outcome);
        if (! $done) {
            return;
        }
        $c->refresh();
        $talk = $c->status === 'completed';
        $label = ($c->kind === 'whatsapp' ? 'Panggilan WhatsApp ' : 'Telepon ').($c->direction === 'in' ? 'masuk' : 'keluar');
        Timelines::add($c->contact, 'call', $label.($talk ? ', '.durasi($c->duration) : ' tidak terjawab').($c->is_simulated ? ' (latihan)' : ''), $c->summary, route('calls.show', $c));
        if ($c->conversation) {
            Router::system($c->conversation, $label.($talk ? ' selesai, '.durasi($c->duration) : ' tidak terjawab'));
        }
        if ($c->dialer_id) {
            self::dialerDone($c, $talk);
        }
        EventBus::fire($talk ? 'call.completed' : 'call.missed', ['contact' => $c->contact, 'conversation' => $c->conversation, 'data' => ['call_id' => $c->uuid, 'direction' => $c->direction, 'kind' => $c->kind, 'phone' => $c->phone, 'duration' => $c->duration, 'wait_seconds' => $c->wait_seconds, 'queue' => $c->queue?->name, 'agent' => $c->user?->name, 'simulated' => $c->is_simulated]]);
        if (! $talk && $c->direction === 'in') {
            self::missed($c);
        }
    }

    private static function closing(Call $c, ?string $outcome): bool
    {
        // Pembaruan bersyarat: dua kabar penutup yang datang bersamaan hanya dihitung sekali.
        $c->refresh();
        $talked = $c->answered_at !== null;
        $n = Call::whereKey($c->id)->whereIn('status', Call::LIVE)->update([
            'status' => $talked ? 'completed' : 'no-answer', 'ended_at' => now(), 'on_hold' => false,
            'duration' => $talked ? max(1, (int) $c->answered_at->diffInSeconds(now())) : 0,
            'wait_seconds' => $talked ? $c->wait_seconds : ($c->queued_at ? (int) $c->queued_at->diffInSeconds(now()) : 0),
            'outcome' => $c->outcome ?? $outcome,
        ]);
        if (! $n) {
            return false;
        }
        self::dropRinging($c);
        foreach ($c->legs()->where('status', 'joined')->get() as $l) {
            $l->update(['status' => 'left', 'left_at' => now()]);
            self::wrap($l);
            try {
                self::gateway($c)->drop($l);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return true;
    }

    /** Telepon masuk yang tidak terjawab: buat tugas telepon balik dan kirim kabar lewat chat bila boleh. */
    private static function missed(Call $c): void
    {
        $who = $c->contact?->owner_id ?? $c->user_id;
        $c->voicemail_url && Notifier::managers('Pesan suara baru', $c->name(), route('calls.show', $c), 'info');
        if (! Task::where('contact_id', $c->contact_id)->where('type', 'call')->whereNull('done_at')->where('title', 'like', 'Telepon balik%')->exists()) {
            Task::create(['title' => 'Telepon balik '.$c->name(), 'type' => 'call', 'contact_id' => $c->contact_id, 'user_id' => $who, 'due_at' => now()->addHour(), 'priority' => 'high']);
        }
        $text = trim((string) Tenant::setting('voice.missed_text', ''));
        $conv = $c->conversation ?? ($c->contact_id ? \App\Models\Conversation::where('contact_id', $c->contact_id)->where('window_expires_at', '>', now())->latest('last_message_at')->first() : null);
        if ($text !== '' && $conv && (! $conv->window_expires_at || $conv->window_expires_at->isFuture())) {
            try {
                Outbound::send($conv, ['body' => $text], ['sender_type' => 'bot']);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    // ------------------------------------------------------------------ daftar telepon

    private static function dialerDone(Call $c, bool $talk): void
    {
        $t = DialerTarget::where('call_id', $c->id)->first();
        if (! $t || $t->status === 'stop') {
            return;
        }
        $again = ! $talk && $t->tries < ($t->dialer->attempts ?? 1);
        $t->update(['status' => $talk ? 'done' : ($again ? 'wait' : 'missed'), 'next_at' => $again ? now()->addMinutes(60) : null]);
    }

    /** Jalankan pesan suara otomatis yang sedang aktif, sesuai batas per menit dan jam tenang. */
    public static function runBlasts(): int
    {
        $n = 0;
        foreach (Dialer::where('type', 'blast')->where('status', 'running')->get() as $d) {
            if (\App\Services\Quiet::active()) {
                continue;
            }
            $sim = ! TwilioGateway::ready();
            foreach ($d->targets()->with('contact')->where('status', 'wait')->where(fn ($q) => $q->whereNull('next_at')->orWhere('next_at', '<=', now()))->limit($d->per_minute)->get() as $t) {
                if (! $t->contact?->phone || $t->contact->opted_out_at || $t->contact->blocked_at) {
                    $t->update(['status' => 'stop']);

                    continue;
                }
                abort_if($sim && ! Tenant::get()->is_demo, 422, 'Akun Twilio belum diisi.');
                $c = Call::create(['direction' => 'out', 'provider' => $sim ? 'demo' : 'twilio', 'contact_id' => $t->contact_id, 'phone' => $t->contact->phone, 'dialer_id' => $d->id, 'status' => 'ringing', 'is_simulated' => $sim]);
                $t->update(['status' => 'calling', 'tries' => $t->tries + 1, 'call_id' => $c->id]);
                try {
                    $c->update(['external_id' => self::gateway($c)->dialCustomer($c, 'siaran')]);
                } catch (\Throwable $e) {
                    report($e);
                    self::finish($c, 'Gagal dihubungi');
                }
                if ($sim) {
                    // Latihan: anggap diangkat dan didengar, tanpa menelepon siapa pun.
                    $c->update(['answered_at' => now()->subSeconds(20), 'status' => 'active']);
                    self::finish($c, 'Latihan, tidak ada yang ditelepon');
                }
                $n++;
            }
            if (! $d->targets()->whereIn('status', ['wait', 'calling'])->exists()) {
                $d->update(['status' => 'done']);
            }
        }

        return $n;
    }

    /** Penjagaan tiap menit: gerakkan antrean dan tutup telepon yang tertinggal. */
    public static function housekeeping(): int
    {
        $n = 0;
        // Browser petugas tertutup di tengah telepon: lepaskan, supaya tidak dianggap masih bicara.
        $gone = CallLeg::with('call')->where('status', 'joined')->where('via', 'browser')->where('joined_at', '<', now()->subMinutes(2))->whereHas('call', fn ($q) => $q->whereIn('status', Call::LIVE)->where('provider', '!=', 'twilio'))->get();
        foreach ($gone as $l) {
            $seen = DB::table('workspace_user')->where('workspace_id', $l->workspace_id)->where('user_id', $l->user_id)->value('phone_seen_at');
            if (! $seen || now()->subMinutes(2)->gt($seen)) {
                self::legEnded($l);
                $n++;
            }
        }
        foreach (Call::whereIn('status', Call::LIVE)->whereNotNull('uuid')->where('provider', '!=', 'manual')->get() as $c) {
            if ($c->created_at->lt(now()->subHours(4)) || (in_array($c->status, ['menu', 'ai', 'voicemail', 'ringing'], true) && $c->updated_at->lt(now()->subMinutes(6)))) {
                self::finish($c);
                $n++;
            } else {
                self::tick($c);
            }
        }

        return $n + self::runBlasts();
    }
}
