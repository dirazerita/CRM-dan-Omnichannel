<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Jam kerja per hari (1 = Senin ... 7 = Minggu) beserta hari libur. */
class BusinessHours
{
    public const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    public static function defaults(): array
    {
        $h = [];
        foreach (range(1, 7) as $d) {
            $h[$d] = ['open' => $d <= 6, 'from' => '08:00', 'to' => $d === 6 ? '14:00' : '17:00'];
        }

        return $h;
    }

    public static function hours(): array
    {
        return array_replace(self::defaults(), Tenant::setting('business_hours', []) ?: []);
    }

    /** Rentang buka pada tanggal tertentu (zona ruang kerja), atau null bila tutup. */
    public static function range(CarbonInterface $localDay): ?array
    {
        $holidays = collect(preg_split('/[\s,]+/', (string) Tenant::setting('holidays', '')))->filter()->all();
        if (in_array($localDay->format('Y-m-d'), $holidays, true)) {
            return null;
        }
        $h = self::hours()[$localDay->dayOfWeekIso] ?? null;
        if (! $h || empty($h['open'])) {
            return null;
        }
        $from = Carbon::parse($localDay->format('Y-m-d').' '.$h['from'], tz());
        $to = Carbon::parse($localDay->format('Y-m-d').' '.$h['to'], tz());

        return $to->gt($from) ? [$from, $to] : null;
    }

    public static function isOpen(?CarbonInterface $at = null): bool
    {
        $local = Carbon::parse($at ?? now())->timezone(tz());
        $r = self::range($local);

        return $r && $local->betweenIncluded($r[0], $r[1]);
    }

    /** Tambah menit, hanya dihitung di dalam jam kerja. */
    public static function addMinutes(CarbonInterface $from, int $minutes, bool $businessOnly = true): Carbon
    {
        $at = Carbon::parse($from)->timezone(tz());
        if (! $businessOnly || ! collect(self::hours())->contains(fn ($h) => ! empty($h['open']))) {
            return $at->addMinutes($minutes)->utc();
        }
        $left = $minutes;
        for ($i = 0; $i < 400; $i++) {
            $r = self::range($at);
            if ($r && $at->lt($r[1])) {
                $at = $at->max($r[0])->copy();
                $avail = (int) floor($at->diffInSeconds($r[1]) / 60);
                if ($left <= $avail) {
                    return $at->addMinutes($left)->utc();
                }
                $left -= $avail;
            }
            $at = $at->copy()->addDay()->startOfDay();
        }

        return $at->utc();
    }
}
