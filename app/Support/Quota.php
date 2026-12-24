<?php

namespace App\Support;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Plan;
use App\Models\Workspace;

/** Batas paket ruang kerja. Tanpa paket berarti tanpa batas. Pesan masuk tidak pernah ditahan. */
class Quota
{
    public const LIMITS = ['members' => 'Anggota', 'channels' => 'Kanal chat', 'contacts' => 'Kontak', 'broadcast' => 'Pesan broadcast per bulan'];

    /** Setelah lewat masa berlaku, masih ada tenggang supaya pembayaran sempat diproses. */
    public const GRACE_DAYS = 7;

    public static function plan(?Workspace $w = null): ?Plan
    {
        $w ??= Tenant::get();

        return $w?->plan_id ? Plan::find($w->plan_id) : null;
    }

    public static function expired(?Workspace $w = null): bool
    {
        $w ??= Tenant::get();

        return $w?->plan_id && $w->plan_until && $w->plan_until->copy()->addDays(self::GRACE_DAYS)->lt(now(tz())->startOfDay());
    }

    public static function used(string $key): int
    {
        return match ($key) {
            'members' => Tenant::get()->users()->wherePivot('is_active', true)->count(),
            'channels' => Channel::count(),
            'contacts' => Contact::count(),
            'broadcast' => Message::whereNotNull('campaign_id')->where('direction', 'out')->where('created_at', '>=', now(tz())->startOfMonth()->utc())->count(),
        };
    }

    /** Alasan ditolak, atau null bila masih boleh. */
    public static function block(string $key, int $add = 1): ?string
    {
        if (! $plan = self::plan()) {
            return null;
        }
        if (self::expired()) {
            return 'Masa berlaku paket '.$plan->name.' sudah habis. Perpanjang dulu untuk menambah data atau mengirim broadcast.';
        }
        $max = $plan->limits[$key] ?? null;

        return $max !== null && self::used($key) + $add > $max ? 'Paket '.$plan->name.' dibatasi '.angka($max).' '.mb_strtolower(self::LIMITS[$key]).'. Naikkan paket untuk menambah.' : null;
    }

    public static function check(string $key, int $add = 1): void
    {
        if ($why = self::block($key, $add)) {
            abort(422, $why);
        }
    }
}
