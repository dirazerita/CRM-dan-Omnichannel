<?php

namespace App\Support;

use App\Models\Workspace;

/** Alamat webhook masuk per ruang kerja. Tokennya diturunkan dari kunci aplikasi, jadi tidak perlu disimpan. */
class IncomingHook
{
    private static function sign(Workspace $w): string
    {
        return substr(hash_hmac('sha256', 'webhook-masuk:'.$w->id.':'.$w->setting('webhook.version', 1), config('app.key')), 0, 40);
    }

    public static function url(Workspace $w): string
    {
        return url('/webhook-masuk/'.$w->id.'-'.self::sign($w));
    }

    public static function resolve(string $token): ?Workspace
    {
        [$id, $sig] = array_pad(explode('-', $token, 2), 2, '');
        $w = ctype_digit($id) ? Workspace::find((int) $id) : null;

        return $w && hash_equals(self::sign($w), $sig) ? $w : null;
    }
}
