<?php

namespace App\Services;

use App\Models\ApiToken;
use App\Support\Oidc;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Notifikasi seketika ke aplikasi Android (Firebase Cloud Messaging) dan iOS (Apple Push).
 * Kuncinya milik pemilik server, disimpan terenkripsi di luar basis data dan repo.
 */
class AppPush
{
    private const FILE = 'push.enc';

    public static function config(): array
    {
        try {
            return Storage::disk('local')->exists(self::FILE) ? json_decode(Crypt::decryptString(Storage::disk('local')->get(self::FILE)), true) ?? [] : [];
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    public static function save(array $new): void
    {
        Storage::disk('local')->put(self::FILE, Crypt::encryptString(json_encode(array_filter($new + self::config()))));
        Cache::forget('fcm-akses');
        Cache::forget('apns-jwt');
    }

    /** google-services.json: dipakai aplikasi Android untuk mendaftar. Isinya memang tidak rahasia. */
    public static function readApp(string $json): array
    {
        $x = json_decode($json, true);
        $c = collect($x['client'] ?? [])->first(fn ($c) => str_starts_with((string) data_get($c, 'client_info.android_client_info.package_name'), 'id.vibetool.crm')) ?? ($x['client'][0] ?? null);
        $out = ['project_id' => data_get($x, 'project_info.project_id'), 'sender_id' => (string) data_get($x, 'project_info.project_number'), 'app_id' => data_get($c, 'client_info.mobilesdk_app_id'), 'api_key' => data_get($c, 'api_key.0.current_key')];
        if (in_array(null, $out, true) || $out['sender_id'] === '') {
            throw new RuntimeException('Berkas itu bukan google-services.json yang lengkap.');
        }

        return $out;
    }

    /** Kunci akun layanan Firebase: dipakai server untuk mengirim. */
    public static function readServer(string $json): array
    {
        $x = json_decode($json, true);
        if (($x['type'] ?? '') !== 'service_account' || empty($x['client_email']) || empty($x['project_id']) || ! @openssl_pkey_get_private((string) ($x['private_key'] ?? ''))) {
            throw new RuntimeException('Berkas itu bukan kunci akun layanan Firebase. Buat di Project settings > Service accounts > Generate new private key.');
        }

        return ['email' => $x['client_email'], 'key' => $x['private_key'], 'project_id' => $x['project_id']];
    }

    public static function readApple(string $p8, string $keyId, string $teamId, string $bundle): array
    {
        $k = @openssl_pkey_get_private($p8);
        if (! $k || (openssl_pkey_get_details($k)['ec']['curve_name'] ?? '') !== 'prime256v1') {
            throw new RuntimeException('Berkas itu bukan kunci .p8 dari Apple Developer.');
        }

        return ['key' => $p8, 'key_id' => trim($keyId), 'team_id' => trim($teamId), 'bundle' => trim($bundle)];
    }

    /** Kirim ke semua perangkat milik orang-orang ini di ruang kerja aktif. */
    public static function send(array $userIds, array $data): void
    {
        $rows = ApiToken::whereIn('user_id', $userIds)->whereNotNull('push_token')->get();
        $cfg = $rows->isEmpty() ? [] : self::config();
        if (! $cfg) {
            return;
        }
        $data = array_map(fn ($v) => mb_strcut((string) $v, 0, 900), array_filter($data, fn ($v) => $v !== null && $v !== ''));
        $job = function () use ($rows, $cfg, $data) {
            foreach ($rows as $t) {
                try {
                    $gone = $t->push_platform === 'ios' ? (isset($cfg['apns']) && self::apple($cfg['apns'], $t, $data)) : (isset($cfg['fcm']) && self::google($cfg['fcm'], $t, $data));
                    // Aplikasi yang sudah dihapus dari HP tidak perlu dikirimi lagi.
                    $gone && ApiToken::withoutGlobalScope('workspace')->whereKey($t->id)->update(['push_token' => null]);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        };
        app()->runningInConsole() ? $job() : defer($job)->always();
    }

    public static function reachable(int $userId): bool
    {
        $c = self::config();

        return $c && ApiToken::where('user_id', $userId)->whereNotNull('push_token')->whereIn('push_platform', array_keys(array_filter(['android' => isset($c['fcm']), 'ios' => isset($c['apns'])])))->exists();
    }

    private static function access(array $k): string
    {
        return Cache::get('fcm-akses') ?? (function () use ($k) {
            $now = time();
            $b = Oidc::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.Oidc::b64(json_encode(['iss' => $k['email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging', 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600], JSON_UNESCAPED_SLASHES));
            openssl_sign($b, $sig, $k['key'], OPENSSL_ALGO_SHA256);
            $r = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $b.'.'.Oidc::b64($sig)]);
            $t = (string) $r->json('access_token');
            if ($t === '') {
                throw new RuntimeException('Firebase menolak kunci server: '.($r->json('error_description') ?? 'kode '.$r->status()));
            }
            Cache::put('fcm-akses', $t, max(60, (int) $r->json('expires_in', 3600) - 300));

            return $t;
        })();
    }

    /** @return bool perangkat sudah tidak terdaftar */
    private static function google(array $k, ApiToken $t, array $data): bool
    {
        $call = ($data['kind'] ?? '') === 'telepon';
        $r = Http::withToken(self::access($k))->timeout(12)->post('https://fcm.googleapis.com/v1/projects/'.$k['project_id'].'/messages:send', ['message' => ['token' => $t->push_token, 'data' => $data, 'android' => ['priority' => 'HIGH', 'ttl' => $call ? '30s' : '86400s']]]);
        if ($r->failed() && $r->status() !== 404) {
            report(new RuntimeException('Notifikasi Android gagal: '.$r->status().' '.$r->json('error.message')));
        }

        return $r->status() === 404 || in_array('UNREGISTERED', array_column((array) $r->json('error.details'), 'errorCode'), true);
    }

    /** Tanda tangan ES256 dari OpenSSL berbentuk DER, sedangkan JWT meminta dua angka 32 byte. */
    public static function es256(string $body, string $key): string
    {
        openssl_sign($body, $der, $key, OPENSSL_ALGO_SHA256);
        $at = 2;
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $n = ord($der[$at + 1]);
            $out .= str_pad(ltrim(substr($der, $at + 2, $n), "\0"), 32, "\0", STR_PAD_LEFT);
            $at += 2 + $n;
        }

        return $out;
    }

    private static function apple(array $k, ApiToken $t, array $data): bool
    {
        // Apple meminta token yang sama dipakai 20 sampai 60 menit.
        $jwt = Cache::remember('apns-jwt', 2400, function () use ($k) {
            $b = Oidc::b64(json_encode(['alg' => 'ES256', 'kid' => $k['key_id']])).'.'.Oidc::b64(json_encode(['iss' => $k['team_id'], 'iat' => time()]));

            return $b.'.'.Oidc::b64(self::es256($b, $k['key']));
        });
        $kind = $data['kind'] ?? 'kabar';
        $call = $kind === 'telepon';
        $body = ['aps' => $kind === 'telepon-selesai' ? ['alert' => ['title' => 'Telepon tidak diangkat', 'body' => $data['body'] ?? ''], 'interruption-level' => 'passive']
            : ['alert' => ['title' => $data['title'] ?? 'CRM', 'body' => $data['body'] ?? ''], 'sound' => 'default', 'interruption-level' => $call ? 'time-sensitive' : 'active'] + (isset($data['chat']) ? ['thread-id' => 'chat-'.$data['chat']] : [])] + $data;
        $id = isset($data['leg']) ? 'telepon-'.$data['leg'] : (isset($data['chat']) ? 'chat-'.$data['chat'] : null);
        $r = Http::withOptions(['version' => 2.0])->withToken($jwt)->timeout(12)->withHeaders(array_filter(['apns-topic' => $k['bundle'], 'apns-push-type' => 'alert', 'apns-priority' => '10', 'apns-expiration' => (string) (time() + ($call ? 30 : 86400)), 'apns-collapse-id' => $id]))
            ->post('https://api.'.($t->push_env === 'sandbox' ? 'sandbox.' : '').'push.apple.com/3/device/'.$t->push_token, $body);
        if ($r->failed() && $r->status() !== 410) {
            $r->status() === 403 && Cache::forget('apns-jwt');
            report(new RuntimeException('Notifikasi iPhone gagal: '.$r->status().' '.$r->json('reason')));
        }

        return $r->status() === 410 || $r->json('reason') === 'BadDeviceToken';
    }
}
