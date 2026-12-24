<?php

namespace App\Voice;

use App\Ai\AgentRunner;
use App\Models\AiAgent;
use App\Models\Call;
use App\Models\CallLeg;
use App\Models\CallMenu;
use App\Models\CallNumber;
use App\Models\CallQueue;
use App\Models\Contact;
use App\Models\Conversation;
use App\Support\BusinessHours;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Support\Str;

/**
 * Jalan cerita sebuah telepon, dijawab dalam TwiML.
 * Webhook Twilio dan halaman Telepon latihan memakai langkah yang sama.
 */
class CallFlow
{
    public const RINGTONE = '/suara/dering.wav';

    public const MUSIC = '/suara/tunggu.wav';

    public static function entryUrl(string $step = 'masuk'): string
    {
        return route('voice.hook', [Tenant::get()->slug, $step]);
    }

    public static function url(Call $c, string $step, ?int $leg = null, array $query = []): string
    {
        return $c->is_simulated ? route('phone.sim.step', [$step, $c->uuid, $leg] + $query) : route('voice.hook', [Tenant::get()->slug, $step, $c->uuid, $leg] + $query);
    }

    public static function handle(string $step, ?string $uuid, ?int $legId, array $in, bool $simulated = false): string
    {
        if ($step === 'masuk') {
            return self::incoming((string) ($in['From'] ?? ''), (string) ($in['To'] ?? ''), $in['CallSid'] ?? null, $simulated);
        }
        if ($step === 'akhir') {
            $c = Call::where('external_id', $in['CallSid'] ?? '-')->first();
            $c?->isLive() && Switchboard::finish($c);

            return (string) Twiml::make();
        }
        $c = Call::where('uuid', (string) $uuid)->where('is_simulated', $simulated)->firstOrFail();
        $leg = $legId ? $c->legs()->findOrFail($legId) : null;

        return (string) match ($step) {
            'menu' => self::menu($c, (int) ($in['m'] ?? 0)),
            'tombol' => self::digit($c, (int) ($in['m'] ?? 0), (string) ($in['Digits'] ?? '')),
            'antre' => self::room($c),
            'tunggu' => self::waiting($c),
            'tahan' => Twiml::make()->tag('Play', ['loop' => 0], asset(self::MUSIC)),
            'dering' => Twiml::make()->tag('Play', ['loop' => 0], asset(self::RINGTONE)),
            'ai' => self::ai($c, (int) ($in['a'] ?? 0), (string) ($in['SpeechResult'] ?? ''), (string) ($in['Digits'] ?? '')),
            'pesan' => self::voicemail($c),
            'pesan-selesai' => self::voicemailDone($c, $in),
            'pelanggan' => self::customer($c),
            'siaran' => self::blast($c),
            'siaran-tombol' => self::blastDigit($c, (string) ($in['Digits'] ?? '')),
            'jawab' => self::legAnswered($c, $leg),
            'terima' => ($in['Digits'] ?? '') === '1' ? self::legJoin($c, $leg) : self::legRefused($leg),
            'kaki' => self::legStatus($leg, $in),
            'status' => self::customerStatus($c, $in),
            'ruang' => self::roomEvent($c, $in),
            'rekaman' => self::recorded($c, $in),
            default => Twiml::make()->tag('Hangup'),
        };
    }

    private static function incoming(string $from, string $to, ?string $sid, bool $sim): string
    {
        $c = $sid ? Call::where('external_id', $sid)->first() : null;
        if (! $c) {
            // Alamat SIP dari PBX kantor berbentuk sip:0812...@alamat.
            $clean = fn (string $x) => preg_replace('/^sips?:|@.*$/', '', $x);
            $phone = Phone::normalize($clean($from));
            $contact = $phone ? Contact::where('phone', $phone)->first() : null;
            if ($contact?->blocked_at) {
                return (string) Twiml::make()->tag('Reject');
            }
            if ($phone && ! $contact) {
                $contact = Contact::create(['name' => Phone::pretty($phone), 'phone' => $phone, 'source' => 'phone', 'lifecycle_stage_id' => \App\Models\LifecycleStage::orderBy('position')->value('id')]);
            }
            $c = Call::create(['direction' => 'in', 'provider' => $sim ? 'demo' : 'twilio', 'kind' => 'phone', 'contact_id' => $contact?->id, 'phone' => $phone, 'dialed' => $clean($to), 'external_id' => $sid, 'status' => 'menu', 'is_simulated' => $sim]);
            $c->step('Telepon masuk'.($to ? ' ke '.$clean($to) : ''));
        }
        $num = CallNumber::where('is_active', true)->whereIn('number', array_unique([$to, ltrim($to, '+'), $c->dialed]))->first();

        return (string) self::goto($c, $num?->entry ?: (string) Tenant::setting('voice.entry', ''));
    }

    /** Tujuan ditulis "menu:3", "queue:2", "ai:1", "user:5", "number:0812", "voicemail", atau "hangup". */
    public static function goto(Call $c, string $target): Twiml
    {
        [$kind, $id] = array_pad(explode(':', $target, 2), 2, null);
        if ($target === '') {
            $q = CallQueue::where('is_active', true)->orderBy('id')->first();
            [$kind, $id] = $q ? ['queue', $q->id] : ['voicemail', null];
        }

        return match ($kind) {
            'menu' => self::menu($c, (int) $id),
            'queue' => self::queue($c, CallQueue::where('is_active', true)->find($id)),
            'ai' => self::aiStart($c, (int) $id),
            'user' => self::direct($c, (int) $id),
            'number' => self::external($c, (string) $id),
            'hangup' => tap(Twiml::make()->say('Terima kasih sudah menelepon.')->tag('Hangup'), fn () => $c->step('Telepon ditutup oleh menu')),
            default => self::voicemail($c),
        };
    }

    private static function menu(Call $c, int $id): Twiml
    {
        $m = CallMenu::where('is_active', true)->find($id);
        if (! $m) {
            return self::voicemail($c);
        }
        $c->update(['status' => 'menu']);
        if (! BusinessHours::isOpen() && $m->closed_greeting) {
            $c->step('Di luar jam kerja');

            return self::voicemail($c, $m->closed_greeting);
        }
        $c->step('Menu: '.$m->name);

        // Tanpa tombol, sapaan diulang sekali lalu masuk ke tujuan cadangan.
        return Twiml::make()->gather(['numDigits' => 1, 'timeout' => 6, 'action' => self::url($c, 'tombol', null, ['m' => $m->id])], $m->greeting)
            ->gather(['numDigits' => 1, 'timeout' => 6, 'action' => self::url($c, 'tombol', null, ['m' => $m->id])], $m->greeting)
            ->tag('Redirect', ['method' => 'POST'], self::url($c, 'tombol', null, ['m' => $m->id]));
    }

    private static function digit(Call $c, int $menuId, string $digits): Twiml
    {
        $m = CallMenu::find($menuId);
        if (! $m) {
            return self::voicemail($c);
        }
        if ($digits === '') {
            $c->step('Tidak menekan tombol');

            return self::goto($c, (string) $m->fallback);
        }
        $o = collect($m->options)->firstWhere('digit', $digits);
        if (! $o) {
            $c->step("Menekan {$digits}, tidak ada di menu");

            return Twiml::make()->say('Pilihan itu tidak ada.')->tag('Redirect', ['method' => 'POST'], self::url($c, 'menu', null, ['m' => $m->id]));
        }
        $c->step("Menekan {$digits}: ".($o['label'] ?? ''));

        return self::goto($c, (string) ($o['target'] ?? ''));
    }

    private static function queue(Call $c, ?CallQueue $q): Twiml
    {
        if (! $q) {
            return self::voicemail($c);
        }
        Switchboard::enqueue($c, $q);

        return self::room($c, $q->greeting);
    }

    private static function direct(Call $c, int $userId): Twiml
    {
        Switchboard::ringUser($c, $userId);

        return self::room($c);
    }

    private static function external(Call $c, string $phone): Twiml
    {
        $c->update(['status' => 'ringing']);
        $c->step('Diteruskan ke '.Phone::pretty(Phone::normalize($phone)));
        Switchboard::addExternal($c, $phone);

        return self::room($c);
    }

    /** Pelanggan masuk ruang bicara dan menunggu sampai petugas datang. */
    private static function room(Call $c, ?string $say = null): Twiml
    {
        $rec = (bool) Tenant::setting('voice.record');

        return Twiml::make()->say($say)->say($rec ? Tenant::setting('voice.record_notice', 'Percakapan ini direkam untuk menjaga mutu layanan.') : null)
            ->room($c->uuid, self::events($c) + ['startConferenceOnEnter' => 'false', 'endConferenceOnExit' => 'true', 'waitUrl' => self::url($c, 'tunggu')], ['action' => self::url($c, 'status', null, ['tutup' => 1])]);
    }

    private static function events(Call $c): array
    {
        return ['statusCallback' => self::url($c, 'ruang'), 'statusCallbackEvent' => 'start end join leave']
            + (Tenant::setting('voice.record') ? ['record' => 'record-from-start', 'recordingStatusCallback' => self::url($c, 'rekaman')] : []);
    }

    private static function waiting(Call $c): Twiml
    {
        Switchboard::tick($c);
        $c->refresh();
        $t = Twiml::make();
        if ($c->status === 'queued' && $c->queue_id) {
            $pos = Call::where('queue_id', $c->queue_id)->where('status', 'queued')->where('queued_at', '<', $c->queued_at)->count() + 1;
            $t->say($pos > 1 ? "Semua petugas sedang melayani. Anda di urutan {$pos}." : 'Mohon tunggu, Anda segera kami sambungkan.');
        }

        return $t->tag('Play', [], asset(self::MUSIC));
    }

    private static function customer(Call $c): Twiml
    {
        Switchboard::customerAnswered($c);

        return Twiml::make()->say(Tenant::setting('voice.record') ? Tenant::setting('voice.record_notice', 'Percakapan ini direkam untuk menjaga mutu layanan.') : null)
            ->room($c->uuid, self::events($c) + ['startConferenceOnEnter' => 'true', 'endConferenceOnExit' => 'true', 'waitUrl' => self::url($c, 'tahan')]);
    }

    // ------------------------------------------------------------------ kaki petugas

    private static function legAnswered(Call $c, CallLeg $leg): Twiml
    {
        // Di HP perlu tekan 1, supaya kotak suara operator tidak dianggap petugas.
        if ($leg->role === 'agent' && $leg->via === 'hp' && $c->direction === 'in') {
            return Twiml::make()->gather(['numDigits' => 1, 'timeout' => 8, 'action' => self::url($c, 'terima', $leg->id)], 'Telepon dari '.$c->name().($c->queue ? ', antrean '.$c->queue->name : '').'. Tekan satu untuk menerima.')->tag('Hangup');
        }

        return self::legJoin($c, $leg);
    }

    private static function legJoin(Call $c, CallLeg $leg): Twiml
    {
        if (! Switchboard::claim($leg)) {
            return Twiml::make()->say('Telepon ini sudah diterima petugas lain.')->tag('Hangup');
        }
        $a = ['startConferenceOnEnter' => 'true', 'endConferenceOnExit' => 'false', 'waitUrl' => self::url($c, $c->direction === 'out' && ! $c->answered_at ? 'dering' : 'tahan')];
        if ($leg->mode === 'listen') {
            $a['muted'] = 'true';
        } elseif ($leg->mode === 'whisper') {
            $a['coach'] = $c->legs()->where('role', 'agent')->where('status', 'joined')->value('external_id');
        }

        return Twiml::make()->room($c->uuid, self::events($c) + $a);
    }

    private static function legRefused(CallLeg $leg): Twiml
    {
        Switchboard::decline($leg);

        return Twiml::make()->tag('Hangup');
    }

    private static function legStatus(CallLeg $leg, array $in): Twiml
    {
        if (in_array($in['CallStatus'] ?? '', ['completed', 'busy', 'no-answer', 'failed', 'canceled'], true)) {
            Switchboard::legEnded($leg, $in['CallStatus']);
        }

        return Twiml::make();
    }

    // ------------------------------------------------------------------ kabar dari penyedia

    private static function customerStatus(Call $c, array $in): Twiml
    {
        $s = $in['CallStatus'] ?? '';
        if (! empty($in['tutup']) || in_array($s, ['completed', 'busy', 'no-answer', 'failed', 'canceled'], true)) {
            // Telepon yang dipindah ke pesan suara juga menutup langkah lama; jangan dianggap selesai.
            if ($c->isLive() && ! ($c->status === 'voicemail' && ! empty($in['tutup']) && ! in_array($s, ['completed'], true))) {
                Switchboard::finish($c, ['busy' => 'Nomor sibuk', 'failed' => 'Nomor tidak bisa dihubungi'][$s] ?? null);
            }
        }

        return Twiml::make();
    }

    private static function roomEvent(Call $c, array $in): Twiml
    {
        if (! $c->conference_sid && ! empty($in['ConferenceSid'])) {
            $c->update(['conference_sid' => $in['ConferenceSid']]);
        }

        return Twiml::make();
    }

    private static function recorded(Call $c, array $in): Twiml
    {
        if (! empty($in['RecordingUrl'])) {
            $c->update(['recording_url' => Str::limit((string) $in['RecordingUrl'], 490, '')]);
        }

        return Twiml::make();
    }

    // ------------------------------------------------------------------ pesan suara

    private static function voicemail(Call $c, ?string $say = null): Twiml
    {
        $c->update(['status' => 'voicemail']);
        $c->step('Diarahkan ke pesan suara');

        return Twiml::make()->say($say ?: Tenant::setting('voice.voicemail_text', 'Maaf, petugas kami belum bisa menerima telepon Anda. Tinggalkan pesan setelah nada, lalu tutup telepon.'))
            ->tag('Record', ['maxLength' => 120, 'playBeep' => 'true', 'timeout' => 5, 'action' => self::url($c, 'pesan-selesai'), 'method' => 'POST'])
            ->tag('Hangup');
    }

    private static function voicemailDone(Call $c, array $in): Twiml
    {
        if (! empty($in['RecordingUrl']) && (int) ($in['RecordingDuration'] ?? 1) > 0) {
            $c->update(['voicemail_url' => Str::limit((string) $in['RecordingUrl'], 490, '')]);
            $c->step('Meninggalkan pesan suara');
        }
        $c->isLive() && Switchboard::finish($c);

        return Twiml::make()->say('Terima kasih. Pesan Anda sudah kami terima.')->tag('Hangup');
    }

    // ------------------------------------------------------------------ AI yang menjawab telepon

    private static function aiStart(Call $c, int $agentId): Twiml
    {
        $a = AiAgent::where('is_active', true)->find($agentId);
        if (! $a) {
            return self::goto($c, '');
        }
        $c->update(['status' => 'ai', 'answered_at' => $c->answered_at ?? now()]);
        $c->step('Dijawab AI: '.$a->name);
        $hello = (string) Tenant::setting('voice.ai_greeting', '') ?: 'Halo, Anda terhubung dengan asisten AI '.Tenant::get()->name.'. Ada yang bisa dibantu?';
        self::talk($c, 'ai', $hello);

        return self::listen($c, $a->id, $hello);
    }

    private static function listen(Call $c, int $agentId, string $say): Twiml
    {
        $url = self::url($c, 'ai', null, ['a' => $agentId]);

        return Twiml::make()->gather(['input' => 'speech dtmf', 'numDigits' => 1, 'speechTimeout' => 'auto', 'timeout' => 6, 'action' => $url], $say)->tag('Redirect', ['method' => 'POST'], $url);
    }

    private static function ai(Call $c, int $agentId, string $heard, string $digits): Twiml
    {
        $a = AiAgent::where('is_active', true)->find($agentId);
        if (! $a || $digits === '0') {
            return self::toHuman($c, 'Penelepon meminta petugas');
        }
        if (trim($heard) === '') {
            $n = collect($c->transcript ?? [])->reverse()->takeWhile(fn ($t) => $t['who'] === 'ai')->count();
            if ($n >= 3) {
                return Twiml::make()->say('Saya tidak mendengar suara Anda. Silakan telepon lagi kapan saja.')->tag('Hangup');
            }
            self::talk($c, 'ai', 'Maaf, saya belum mendengar Anda. Bisa diulang?');

            return self::listen($c, $a->id, 'Maaf, saya belum mendengar Anda. Bisa diulang?');
        }
        self::talk($c, 'customer', $heard);
        $history = collect($c->transcript)->map(fn ($t) => ['role' => $t['who'] === 'ai' ? 'assistant' : 'user', 'content' => $t['text']])->skipUntil(fn ($t) => $t['role'] === 'user')->values()->all();
        $conv = Conversation::with('contact', 'channel')->where('contact_id', $c->contact_id ?? 0)->latest('id')->first();
        $dry = ! $conv;
        $conv ??= (new Conversation(['contact_id' => $c->contact_id]))->setRelation('contact', $c->contact ?? new Contact(['name' => 'Penelepon']));
        $r = AgentRunner::think($a, $conv, $heard, $history, $dry);
        $text = trim(preg_replace(['/https?:\/\/\S+/', '/[*_#`>]+/', '/\s+/'], [' ', '', ' '], $r['text']));
        if ($text !== '') {
            self::talk($c, 'ai', $text);
        }
        if ($r['handoff'] !== null) {
            $c->update(['summary' => $r['summary'] ?: 'AI menyerahkan ke petugas: '.$r['handoff']]);

            return self::toHuman($c, 'AI menyerahkan: '.$r['handoff'], $text ?: 'Baik, saya sambungkan ke petugas kami. Mohon tunggu.');
        }

        return self::listen($c, $a->id, $text ?: 'Maaf, bisa diulang?');
    }

    private static function toHuman(Call $c, string $why, ?string $say = null): Twiml
    {
        $c->step($why);
        $q = CallQueue::where('is_active', true)->find(Tenant::setting('voice.ai_queue')) ?? CallQueue::where('is_active', true)->orderBy('id')->first();
        if (! $q) {
            return self::voicemail($c, $say);
        }
        Switchboard::enqueue($c, $q);

        return self::room($c, $say);
    }

    private static function talk(Call $c, string $who, string $text): void
    {
        $c->update(['transcript' => [...($c->transcript ?? []), ['who' => $who, 'text' => Str::limit($text, 1500), 'at' => now()->toIso8601String()]]]);
    }

    // ------------------------------------------------------------------ pesan suara ke banyak nomor

    private static function blast(Call $c): Twiml
    {
        $d = \App\Models\Dialer::find($c->dialer_id);
        $c->update(['status' => 'active', 'answered_at' => $c->answered_at ?? now()]);
        $text = (string) $d?->scriptFor($c->contact);
        $end = ($d?->queue_id ? ' Tekan 1 untuk bicara dengan petugas.' : '').' Tekan 9 bila tidak mau ditelepon lagi.';

        return Twiml::make()->gather(['numDigits' => 1, 'timeout' => 6, 'action' => self::url($c, 'siaran-tombol')], $text.$end)->say('Terima kasih.')->tag('Hangup');
    }

    private static function blastDigit(Call $c, string $digit): Twiml
    {
        $d = \App\Models\Dialer::find($c->dialer_id);
        \App\Models\DialerTarget::where('call_id', $c->id)->update(['digit' => $digit]);
        $c->step('Menekan '.$digit);
        if ($digit === '1' && $d?->queue) {
            return self::queue($c, $d->queue);
        }
        if ($digit === '9') {
            $c->contact?->update(['opted_out_at' => now()]);
            \App\Models\DialerTarget::where('call_id', $c->id)->update(['status' => 'stop']);

            return Twiml::make()->say('Baik, nomor Anda tidak akan kami telepon untuk promosi lagi.')->tag('Hangup');
        }

        return Twiml::make()->say('Terima kasih.')->tag('Hangup');
    }
}
