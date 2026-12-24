<?php

namespace App\Support;

class Phone
{
    /** Ubah ke format internasional tanpa tanda plus: 0812... menjadi 62812... */
    public static function normalize(?string $phone, string $country = '62'): ?string
    {
        $raw = trim((string) $phone);
        $d = preg_replace('/\D/', '', $raw);
        if ($d === '') {
            return null;
        }
        if (str_starts_with($raw, '+')) {
            return $d;
        }
        if (str_starts_with($d, '00')) {
            return substr($d, 2);
        }
        if (str_starts_with($d, '0')) {
            return $country.substr($d, 1);
        }
        if (str_starts_with($d, '8') && strlen($d) >= 9 && strlen($d) <= 12) {
            return $country.$d;
        }

        return $d;
    }

    public static function pretty(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }
        if (str_starts_with($phone, '62')) {
            return '+62 '.trim(chunk_split(substr($phone, 2), 4, '-'), '-');
        }

        return '+'.$phone;
    }

    public static function shown(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }
        if (auth()->check() && ! auth()->user()->hasPermission('contacts.reveal')) {
            return '+'.substr($phone, 0, 4).'••••'.substr($phone, -3);
        }

        return self::pretty($phone);
    }

    /** Cari nomor HP Indonesia di dalam teks bebas. */
    public static function find(?string $text): ?string
    {
        if (preg_match('/(?<!\d)(?:\+?62|0)8[\d\s\-]{8,14}(?!\d)/', (string) $text, $m)) {
            $n = self::normalize($m[0]);

            return $n && strlen($n) >= 11 && strlen($n) <= 15 ? $n : null;
        }

        return null;
    }
}
