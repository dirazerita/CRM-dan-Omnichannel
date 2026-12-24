<?php

namespace App\Services;

use App\Support\Tenant;
use Carbon\Carbon;

/** Jam tenang: pesan promosi tidak dikirim malam hari. */
class Quiet
{
    public static function active(?Carbon $at = null): bool
    {
        return ! self::after($at ?? now())->eq($at ?? now());
    }

    public static function after(Carbon $at): Carbon
    {
        $from = (string) Tenant::setting('campaign.quiet_from', '21:00');
        $to = (string) Tenant::setting('campaign.quiet_to', '08:00');
        if ($from === $to || $from === '' || $to === '') {
            return $at;
        }
        $l = $at->copy()->timezone(tz());
        $now = $l->format('H:i');
        $inside = $from < $to ? ($now >= $from && $now < $to) : ($now >= $from || $now < $to);
        if (! $inside) {
            return $at;
        }
        $end = $l->copy()->setTimeFromTimeString($to);
        if ($end->lte($l)) {
            $end->addDay();
        }

        return $end->utc();
    }
}
