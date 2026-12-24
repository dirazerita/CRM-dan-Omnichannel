<?php

namespace App\Support;

use App\Models\Workspace;
use Closure;

/**
 * Ruang kerja (bisnis) yang sedang aktif. Semua model ber-workspace menyaring datanya lewat kelas ini.
 * Bila tidak ada ruang kerja aktif, kueri tidak mengembalikan apa pun (gagal tertutup),
 * kecuali di dalam Tenant::bypass().
 */
class Tenant
{
    private static ?Workspace $current = null;

    private static int $bypass = 0;

    public static function set(?Workspace $workspace): void
    {
        self::$current = $workspace;
    }

    public static function get(): ?Workspace
    {
        return self::$current;
    }

    public static function id(): ?int
    {
        return self::$current?->id;
    }

    public static function bypassed(): bool
    {
        return self::$bypass > 0;
    }

    /** Jalankan sesuatu atas nama satu ruang kerja, lalu kembalikan keadaan semula. */
    public static function run(Workspace|int $workspace, Closure $fn): mixed
    {
        $workspace = is_int($workspace) ? Workspace::findOrFail($workspace) : $workspace;
        [$before, $bypass] = [self::$current, self::$bypass];
        self::$current = $workspace;
        self::$bypass = 0;
        try {
            return $fn($workspace);
        } finally {
            self::$current = $before;
            self::$bypass = $bypass;
        }
    }

    public static function bypass(Closure $fn): mixed
    {
        self::$bypass++;
        try {
            return $fn();
        } finally {
            self::$bypass--;
        }
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        return data_get(self::$current?->settings, $key, $default);
    }

    public static function secret(string $key, mixed $default = null): mixed
    {
        return data_get(self::$current?->secrets, $key, $default);
    }
}
