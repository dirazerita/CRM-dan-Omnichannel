<?php

use App\Support\Tenant;
use Carbon\CarbonInterface;

if (! function_exists('rupiah')) {
    function rupiah(float|int|string|null $n): string
    {
        $cur = Tenant::get()?->currency ?? 'IDR';

        return ($cur === 'IDR' ? 'Rp' : $cur.' ').number_format((float) $n, $cur === 'IDR' ? 0 : 2, ',', '.');
    }
}

if (! function_exists('ringkas')) {
    /** Angka ringkas: 1.250.000 menjadi 1,3 jt. */
    function ringkas(float|int|null $n): string
    {
        $n = (float) $n;
        foreach ([[1e9, 'M'], [1e6, 'jt'], [1e3, 'rb']] as [$div, $unit]) {
            if (abs($n) >= $div) {
                $v = $n / $div;

                return str_replace(',0', '', number_format($v, abs($v) >= 100 ? 0 : 1, ',', '.')).' '.$unit;
            }
        }

        return number_format($n, 0, ',', '.');
    }
}

if (! function_exists('angka')) {
    /** Angka gaya Indonesia. Nol di belakang koma tidak ditulis: 2,50 menjadi 2,5 dan 1,00 menjadi 1. */
    function angka(float|int|string|null $n, int $dec = 0): string
    {
        $s = number_format((float) $n, $dec, ',', '.');

        return $dec ? rtrim(rtrim($s, '0'), ',') : $s;
    }
}

if (! function_exists('sumber')) {
    /** Nama asal kontak atau pesanan yang enak dibaca. */
    function sumber(?string $s): string
    {
        if (! $s) {
            return '-';
        }
        $t = \App\Omni\ChannelTypes::all();

        return \App\Services\Orders::SOURCES[$s] ?? $t[$s]['short'] ?? ['ad' => 'Iklan', 'formulir' => 'Formulir', 'booking' => 'Booking', 'tiket' => 'Tiket', 'webhook' => 'Webhook', 'repeat' => 'Belanja lagi', 'portal' => 'Halaman tiket', 'deals' => 'Deal', 'phone' => 'Telepon'][$s] ?? ucfirst($s);
    }
}

if (! function_exists('angka_dari')) {
    /** Baca angka gaya Indonesia atau Inggris: "Rp 1.250.000,50", "1,250.50", "85000". */
    function angka_dari(string|int|float|null $v): float
    {
        $s = preg_replace('/[^0-9.,\-]/', '', (string) $v);
        $dot = strrpos($s, '.');
        $com = strrpos($s, ',');
        if ($dot !== false && $com !== false) {
            $s = $com > $dot ? str_replace(['.', ','], ['', '.'], $s) : str_replace(',', '', $s);
        } elseif ($dot !== false || $com !== false) {
            $c = $dot !== false ? '.' : ',';
            // Satu pemisah dengan tepat tiga angka di belakang berarti ribuan.
            $s = substr_count($s, $c) > 1 || preg_match('/'.preg_quote($c).'\d{3}$/', $s) ? str_replace($c, '', $s) : str_replace($c, '.', $s);
        }

        return (float) $s;
    }
}

if (! function_exists('tz')) {
    function tz(): string
    {
        return Tenant::get()?->timezone ?? 'Asia/Jakarta';
    }
}

if (! function_exists('waktu')) {
    /** Tampilkan waktu di zona ruang kerja. */
    function waktu(CarbonInterface|string|null $t, string $format = 'j M Y H:i'): string
    {
        if (! $t) {
            return '-';
        }

        return \Carbon\Carbon::parse($t)->timezone(tz())->locale('id')->translatedFormat($format);
    }
}

if (! function_exists('lalu')) {
    function lalu(CarbonInterface|null $t): string
    {
        return $t ? $t->locale('id')->diffForHumans() : '-';
    }
}

if (! function_exists('dari_lokal')) {
    /** Masukan tanggal dari formulir (zona ruang kerja) menjadi UTC. */
    function dari_lokal(?string $value): ?\Carbon\Carbon
    {
        return $value ? \Carbon\Carbon::parse($value, tz())->utc() : null;
    }
}

if (! function_exists('durasi')) {
    function durasi(float|int|null $seconds): string
    {
        if ($seconds === null) {
            return '-';
        }
        $s = (int) round($seconds);
        if ($s < 60) {
            return $s.' dtk';
        }
        if ($s < 3600) {
            return intdiv($s, 60).' mnt';
        }
        if ($s < 86400) {
            return intdiv($s, 3600).' j '.intdiv($s % 3600, 60).' mnt';
        }

        return intdiv($s, 86400).' hr '.intdiv($s % 86400, 3600).' j';
    }
}

if (! function_exists('izin')) {
    function izin(string $permission): bool
    {
        return (bool) auth()->user()?->hasPermission($permission);
    }
}

if (! function_exists('tv')) {
    /** Tulisan variabel template, misalnya {{nama}}, untuk dipakai di atribut komponen Blade. */
    function tv(string $nama): string
    {
        return '{'.'{'.$nama.'}'.'}';
    }
}

if (! function_exists('jarak')) {
    function jarak(int|float|null $m): string
    {
        return $m === null ? '-' : ($m < 1000 ? angka($m).' m' : angka($m / 1000, 1).' km');
    }
}
