<?php

namespace App\Voice;

use App\Models\Call;
use App\Models\CallLeg;
use App\Models\User;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Twilio Programmable Voice. Dok: www.twilio.com/docs/voice */
class TwilioGateway implements Gateway
{
    public static function ready(): bool
    {
        return Tenant::secret('voice.sid') && Tenant::secret('voice.token') && Tenant::setting('voice.from');
    }

    /** Telepon di browser perlu API key tersendiri. */
    public static function browserReady(): bool
    {
        return self::ready() && Tenant::secret('voice.key_sid') && Tenant::secret('voice.key_secret');
    }

    /** Token akses untuk telepon di browser, berlaku satu jam. */
    public static function token(User $u): string
    {
        $b = fn ($x) => rtrim(strtr(base64_encode(is_string($x) ? $x : json_encode($x, JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
        $key = (string) Tenant::secret('voice.key_sid');
        $now = now()->timestamp;
        $body = $b(['typ' => 'JWT', 'alg' => 'HS256', 'cty' => 'twilio-fpa;v=1']).'.'.$b([
            'jti' => $key.'-'.$now, 'iss' => $key, 'sub' => (string) Tenant::secret('voice.sid'), 'iat' => $now, 'exp' => $now + 3600,
            'grants' => ['identity' => self::identity($u->id), 'voice' => ['incoming' => ['allow' => true]]],
        ]);

        return $body.'.'.$b(hash_hmac('sha256', $body, (string) Tenant::secret('voice.key_secret'), true));
    }

    public static function identity(int $userId): string
    {
        return 'w'.Tenant::id().'u'.$userId;
    }

    public function api(string $path, array $data = [], string $method = 'post'): Response
    {
        $sid = (string) Tenant::secret('voice.sid');
        try {
            $r = Http::withBasicAuth($sid, (string) Tenant::secret('voice.token'))->timeout(12)->asForm()->{$method}('https://api.twilio.com/2010-04-01/Accounts/'.$sid.$path, $data);
        } catch (\Throwable $e) {
            report($e);
            abort(422, 'Twilio tidak bisa dihubungi. Coba lagi.');
        }

        return $r;
    }

    /** Nomor biasa, atau alamat SIP bila bisnis memakai trunk SIP sendiri untuk telepon keluar. */
    public static function target(string $phone): string
    {
        $sip = (string) Tenant::setting('voice.sip_out');

        return $sip !== '' ? 'sip:'.str_replace('{nomor}', $phone, preg_replace('/^sips?:/', '', $sip)) : '+'.$phone;
    }

    private function dial(string $to, string $url, string $status, int $timeout): string
    {
        $r = $this->api('/Calls.json', ['To' => $to, 'From' => (string) Tenant::setting('voice.from'), 'Url' => $url, 'StatusCallback' => $status, 'StatusCallbackEvent' => 'initiated ringing answered completed', 'Timeout' => $timeout]);
        abort_unless($r->successful(), 422, 'Twilio menolak: '.($r->json('message') ?: 'kode '.$r->status()));

        return (string) $r->json('sid');
    }

    public function ring(Call $call, CallLeg $leg, bool $ready = false): ?string
    {
        if ($leg->via === 'app' && ! $ready) {
            return null;
        }
        $to = match ($leg->via) {
            'browser', 'app' => 'client:'.self::identity((int) $leg->user_id).'?leg='.$leg->id,
            'sip' => $leg->address,
            default => self::target((string) Phone::normalize($leg->address)),
        };

        return $this->dial($to, CallFlow::url($call, 'jawab', $leg->id), CallFlow::url($call, 'kaki', $leg->id), $leg->role === 'agent' ? max(10, (int) ($call->queue?->ring_seconds ?? 25)) : 40);
    }

    public function drop(CallLeg $leg): void
    {
        if ($leg->external_id) {
            $this->api('/Calls/'.$leg->external_id.'.json', ['Status' => 'completed']);
        }
    }

    public function dialCustomer(Call $call, string $step = 'pelanggan'): ?string
    {
        return $this->dial(self::target((string) $call->phone), CallFlow::url($call, $step), CallFlow::url($call, 'status'), 35);
    }

    public function hangup(Call $call): void
    {
        if ($call->external_id) {
            $this->api('/Calls/'.$call->external_id.'.json', ['Status' => 'completed']);
        }
    }

    public function hold(Call $call, bool $on): void
    {
        abort_unless($call->conference_sid && $call->external_id, 422, 'Sambungan belum siap. Coba sebentar lagi.');
        $this->api('/Conferences/'.$call->conference_sid.'/Participants/'.$call->external_id.'.json', ['Hold' => $on ? 'true' : 'false', 'HoldUrl' => CallFlow::url($call, 'tahan')]);
    }

    public function send(Call $call, string $step): void
    {
        $this->api('/Calls/'.$call->external_id.'.json', ['Url' => CallFlow::url($call, $step), 'Method' => 'POST']);
    }

    /** Ambil nomor di akun Twilio lalu arahkan telepon masuknya ke aplikasi ini. */
    public function syncNumbers(): int
    {
        $r = $this->api('/IncomingPhoneNumbers.json', ['PageSize' => 100], 'get');
        abort_unless($r->successful(), 422, 'Twilio menolak: '.($r->json('message') ?: 'kode '.$r->status()));
        $n = 0;
        foreach ($r->json('incoming_phone_numbers') ?? [] as $x) {
            if (empty($x['capabilities']['voice'])) {
                continue;
            }
            $u = $this->api('/IncomingPhoneNumbers/'.$x['sid'].'.json', ['VoiceUrl' => CallFlow::entryUrl(), 'VoiceMethod' => 'POST']);
            if ($u->successful()) {
                \App\Models\CallNumber::updateOrCreate(['number' => $x['phone_number']], ['name' => $x['friendly_name'] ?? null, 'external_id' => $x['sid']]);
                $n++;
            }
        }

        return $n;
    }

    /** Ambil berkas rekaman dari Twilio. Alamatnya tidak pernah dibagikan ke browser. */
    public function recording(string $url): Response
    {
        abort_unless(parse_url($url, PHP_URL_HOST) === 'api.twilio.com', 404);

        return Http::withBasicAuth((string) Tenant::secret('voice.sid'), (string) Tenant::secret('voice.token'))->timeout(60)->get($url.'.mp3');
    }
}
