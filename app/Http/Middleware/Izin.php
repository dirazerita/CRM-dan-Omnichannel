<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class Izin
{
    public function handle(Request $request, Closure $next, string $permission)
    {
        abort_unless($request->user()?->hasPermission($permission), 403, 'Peran Anda tidak punya izin untuk halaman ini.');

        return $next($request);
    }
}
