<?php

namespace App\Support;

/** Kode verifikasi dua langkah (RFC 6238), cocok dengan Google Authenticator dan sejenisnya. */
class Totp
{
    private const ABC = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function secret(): string
    {
        return implode('', array_map(fn () => self::ABC[random_int(0, 31)], range(1, 32)));
    }

    public static function code(string $secret, ?int $step = null): string
    {
        $bits = '';
        foreach (str_split(strtoupper($secret)) as $c) {
            $bits .= str_pad(decbin(max(0, (int) strpos(self::ABC, $c))), 5, '0', STR_PAD_LEFT);
        }
        $key = implode('', array_map(fn ($b) => chr(bindec($b)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));
        $h = hash_hmac('sha1', pack('J', $step ?? intdiv(time(), 30)), $key, true);
        $o = ord($h[19]) & 15;

        return str_pad((string) ((unpack('N', substr($h, $o, 4))[1] & 0x7FFFFFFF) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function check(string $secret, string $code): bool
    {
        $now = intdiv(time(), 30);
        foreach ([-1, 0, 1] as $d) {
            if (hash_equals(self::code($secret, $now + $d), preg_replace('/\D/', '', $code))) {
                return true;
            }
        }

        return false;
    }

    public static function url(string $secret, string $account): string
    {
        $app = config('app.name');

        return 'otpauth://totp/'.rawurlencode($app.':'.$account).'?secret='.$secret.'&issuer='.rawurlencode($app);
    }
}
