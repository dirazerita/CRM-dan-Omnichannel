<?php

namespace App\Support;

/** Jarak dan urutan kunjungan. Jarak dihitung garis lurus, bukan jarak jalan. */
class Geo
{
    public static function meters(float $a, float $b, float $c, float $d): int
    {
        $x = sin(deg2rad($c - $a) / 2) ** 2 + cos(deg2rad($a)) * cos(deg2rad($c)) * sin(deg2rad($d - $b) / 2) ** 2;

        return (int) round(12742000 * asin(min(1, sqrt($x))));
    }

    /** Baca "-6.2, 106.8" atau tautan Google Maps. @return ?array{0:float,1:float} */
    public static function parse(?string $s): ?array
    {
        $s = trim((string) $s);
        if (! preg_match('/^(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)$/', $s, $m) && ! preg_match('/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/', $s, $m) && ! preg_match('/[@=](-?\d+\.\d+)(?:,|%2C)\s*(-?\d+\.\d+)/i', $s, $m)) {
            return null;
        }

        return abs((float) $m[1]) <= 90 && abs((float) $m[2]) <= 180 ? [(float) $m[1], (float) $m[2]] : null;
    }

    /**
     * Urutkan titik dari posisi awal: tetangga terdekat, lalu dirapikan dengan menukar ruas yang bersilangan.
     *
     * @param  list<array{lat:float,lng:float}>  $stops
     * @return array{0:list<array>,1:int} titik terurut dan total meter
     */
    public static function route(float $lat, float $lng, array $stops): array
    {
        $m = fn ($a, $b) => self::meters($a['lat'], $a['lng'], $b['lat'], $b['lng']);
        $path = [['lat' => $lat, 'lng' => $lng]];
        while ($stops) {
            $last = end($path);
            usort($stops, fn ($a, $b) => $m($last, $a) <=> $m($last, $b));
            $path[] = array_shift($stops);
        }
        $n = count($path);
        for ($turn = 0, $better = true; $better && $turn < 20; $turn++) {
            $better = false;
            for ($i = 1; $i < $n - 1; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $now = $m($path[$i - 1], $path[$i]) + ($j + 1 < $n ? $m($path[$j], $path[$j + 1]) : 0);
                    $new = $m($path[$i - 1], $path[$j]) + ($j + 1 < $n ? $m($path[$i], $path[$j + 1]) : 0);
                    if ($new < $now) {
                        array_splice($path, $i, $j - $i + 1, array_reverse(array_slice($path, $i, $j - $i + 1)));
                        $better = true;
                    }
                }
            }
        }
        $total = 0;
        for ($i = 1; $i < $n; $i++) {
            $total += $path[$i]['leg'] = $m($path[$i - 1], $path[$i]);
        }

        return [array_slice($path, 1), $total];
    }
}
