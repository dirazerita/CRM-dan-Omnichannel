<?php

namespace App\Http\Middleware;

use App\Models\Workspace;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/** Pasang ruang kerja aktif dan pastikan pengguna memang anggotanya. */
class SetWorkspace
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $m = $user->current_workspace_id ? $user->membership($user->current_workspace_id) : null;
        if (! $m || ! $m->is_active) {
            $ws = $user->workspaces()->wherePivot('is_active', true)->first();
            if (! $ws) {
                auth()->logout();

                return redirect()->route('login')->with('gagal', 'Akun Anda belum punya ruang kerja aktif. Hubungi admin.');
            }
            $user->update(['current_workspace_id' => $ws->id]);
        }
        $ws = Workspace::findOrFail($user->current_workspace_id);
        abort_unless(self::ipAllowed($ws, $user, $request->ip()), 403, 'Akses dari alamat IP ini tidak diizinkan.');
        Tenant::set($ws);
        if (! $user->last_seen_at || $user->last_seen_at->lt(now()->subMinute())) {
            $user->forceFill(['last_seen_at' => now()])->saveQuietly();
        }
        if ($ws->setting('security.require_2fa') && ! $user->two_factor_enabled_at && ! $request->routeIs('profile*', 'logout')) {
            return redirect()->route('profile')->with('gagal', 'Ruang kerja ini mewajibkan verifikasi dua langkah. Nyalakan dulu di sini.');
        }

        return $next($request);
    }

    public static function ipAllowed(Workspace $ws, $user, ?string $ip): bool
    {
        $allow = array_filter(preg_split('/[\s,]+/', (string) $ws->setting('security.ip_allow', '')));

        return ! $allow || $user->membership($ws->id)?->role_key === 'owner' || IpUtils::checkIp((string) $ip, $allow);
    }

    public function terminate(): void
    {
        // Pekerjaan setelah respons memasang ruang kerjanya sendiri lewat Tenant::run.
    }
}
