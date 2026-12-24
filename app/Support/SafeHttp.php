<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Permintaan HTTP ke alamat yang diisi pengguna. Menolak alamat jaringan internal (SSRF). */
class SafeHttp
{
    public static function check(string $url): array
    {
        $p = parse_url($url);
        $host = trim($p['host'] ?? '', '[]');
        if (! in_array($p['scheme'] ?? '', ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('Alamat harus diawali http:// atau https://');
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (! $ips) {
            throw new RuntimeException('Alamat '.$host.' tidak ditemukan.');
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('Alamat jaringan internal tidak diizinkan.');
            }
        }

        return [$host, $p['port'] ?? ($p['scheme'] === 'https' ? 443 : 80), $ips[0]];
    }

    public static function to(string $url): PendingRequest
    {
        $opts = ['allow_redirects' => false];
        // Lewat proxy keluar, pencarian nama host dilakukan proxy; tanpa proxy, kunci ke IP yang sudah diperiksa.
        if (! app()->runningUnitTests() || ! config('app.skip_dns_check')) {
            [$host, $port, $ip] = self::check($url);
            $opts['curl'] = [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]];
        }

        return Http::timeout(20)->connectTimeout(8)->withOptions($opts);
    }
}
