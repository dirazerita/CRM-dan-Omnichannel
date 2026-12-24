<?php

namespace App\Support;

use RuntimeException;

/** Klien OpenID Connect: alur kode dengan PKCE, dan tanda tangan ID token diperiksa. */
class Oidc
{
    public function __construct(private string $issuer, private string $id, private string $secret) {}

    private function config(): array
    {
        $r = SafeHttp::to($u = rtrim($this->issuer, '/').'/.well-known/openid-configuration')->acceptJson()->get($u);
        $c = $r->json();
        if (! is_array($c) || empty($c['authorization_endpoint']) || empty($c['token_endpoint']) || empty($c['jwks_uri'])) {
            throw new RuntimeException('Alamat penerbit SSO tidak menjawab dengan benar.');
        }
        if (rtrim((string) ($c['issuer'] ?? ''), '/') !== rtrim($this->issuer, '/')) {
            throw new RuntimeException('Penerbit SSO tidak cocok. Untuk Microsoft, pakai ID tenant perusahaan Anda, bukan "common".');
        }

        return $c;
    }

    public function authUrl(string $redirect, string $state, string $nonce, string $verifier): string
    {
        return $this->config()['authorization_endpoint'].'?'.http_build_query(['response_type' => 'code', 'client_id' => $this->id, 'redirect_uri' => $redirect, 'scope' => 'openid email profile', 'state' => $state, 'nonce' => $nonce, 'code_challenge' => self::b64(hash('sha256', $verifier, true)), 'code_challenge_method' => 'S256']);
    }

    /** @return array klaim yang sudah diperiksa */
    public function claims(string $code, string $redirect, string $nonce, string $verifier): array
    {
        $c = $this->config();
        $r = SafeHttp::to($c['token_endpoint'])->asForm()->acceptJson()->post($c['token_endpoint'], ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect, 'client_id' => $this->id, 'client_secret' => $this->secret, 'code_verifier' => $verifier]);
        $jwt = (string) $r->json('id_token');
        $p = explode('.', $jwt);
        if (count($p) !== 3) {
            throw new RuntimeException('Penyedia SSO menolak: '.mb_substr((string) ($r->json('error_description') ?? $r->json('error') ?? 'kode '.$r->status()), 0, 200));
        }
        [$head, $x] = [json_decode(self::unb64($p[0]), true), json_decode(self::unb64($p[1]), true)];
        // Hanya RS256 yang diterima. "none" dan HS256 membuka jalan pemalsuan token.
        if (($head['alg'] ?? '') !== 'RS256' || ! is_array($x)) {
            throw new RuntimeException('Jenis tanda tangan token SSO tidak didukung.');
        }
        $keys = SafeHttp::to($c['jwks_uri'])->acceptJson()->get($c['jwks_uri'])->json('keys') ?? [];
        $ok = false;
        foreach ($keys as $k) {
            if (($k['kty'] ?? '') === 'RSA' && (! isset($head['kid'], $k['kid']) || hash_equals((string) $k['kid'], (string) $head['kid']))) {
                $ok = $ok || openssl_verify($p[0].'.'.$p[1], self::unb64($p[2]), self::pem((string) $k['n'], (string) $k['e']), OPENSSL_ALGO_SHA256) === 1;
            }
        }
        $aud = (array) ($x['aud'] ?? []);
        $bad = match (true) {
            ! $ok => 'tanda tangan', rtrim((string) ($x['iss'] ?? ''), '/') !== rtrim($this->issuer, '/') => 'penerbit', ! in_array($this->id, $aud, true) || (count($aud) > 1 && ($x['azp'] ?? '') !== $this->id) => 'penerima',
            (int) ($x['exp'] ?? 0) < time() - 60 => 'masa berlaku', ! hash_equals($nonce, (string) ($x['nonce'] ?? '')) => 'sesi', default => null,
        };
        if ($bad) {
            throw new RuntimeException('Token SSO ditolak: '.$bad.' tidak cocok.');
        }

        return $x;
    }

    public static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private static function unb64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'));
    }

    /** Susun kunci publik RSA (modulus dan eksponen) menjadi PEM. */
    private static function pem(string $n, string $e): string
    {
        $len = fn (string $b) => strlen($b) < 128 ? chr(strlen($b)) : chr(0x80 | strlen($h = ltrim(pack('N', strlen($b)), "\0"))).$h;
        $int = function (string $b) use ($len) {
            $b = ltrim($b, "\0");
            $b = $b === '' || ord($b[0]) > 0x7F ? "\0".$b : $b;

            return "\x02".$len($b).$b;
        };
        $seq = fn (string $b) => "\x30".$len($b).$b;
        $key = $seq($int(self::unb64($n)).$int(self::unb64($e)));
        $bits = "\x03".$len("\0".$key)."\0".$key;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($seq($seq("\x06\x09\x2A\x86\x48\x86\xF7\x0D\x01\x01\x01\x05\x00").$bits)), 64, "\n")."-----END PUBLIC KEY-----\n";
    }
}
