<?php

namespace App\Http\Middleware;

use App\Models\ApiToken as Token;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;

/** Autentikasi API: header Authorization: Bearer crm_... */
class ApiToken
{
    public function handle(Request $request, Closure $next)
    {
        $t = $request->bearerToken() ? Token::withoutGlobalScope('workspace')->where('token_hash', hash('sha256', $request->bearerToken()))->first() : null;
        if (! $t) {
            return response()->json(['message' => 'Token tidak berlaku.'], 401);
        }
        Tenant::set(Workspace::find($t->workspace_id));
        $user = User::find($t->user_id);
        if (! $user?->membership()?->is_active) {
            return response()->json(['message' => 'Pemilik token sudah tidak aktif.'], 401);
        }
        auth()->setUser($user);
        // Aplikasi HP dipakai orang, jadi ikut batas alamat IP yang sama dengan web.
        if (str_starts_with($t->name, 'Aplikasi: ') && ! SetWorkspace::ipAllowed(Tenant::get(), $user, $request->ip())) {
            return response()->json(['message' => 'Akses dari alamat IP ini tidak diizinkan.'], 403);
        }
        if (! $t->last_used_at || $t->last_used_at->lt(now()->subMinute())) {
            $t->update(['last_used_at' => now()]);
        }
        $request->attributes->set('can_write', $t->can_write);
        if (! $request->isMethodSafe() && ! $t->can_write && ! $request->is('mcp')) {
            return response()->json(['message' => 'Token ini hanya bisa membaca.'], 403);
        }

        return $next($request);
    }
}
