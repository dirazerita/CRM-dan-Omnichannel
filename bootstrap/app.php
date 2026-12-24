<?php

use App\Http\Middleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware as Config;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: '',
    )
    ->withMiddleware(function (Config $m): void {
        $m->alias(['ws' => Middleware\SetWorkspace::class, 'izin' => Middleware\Izin::class, 'token' => Middleware\ApiToken::class]);
        // Ruang kerja harus terpasang sebelum model di alamat URL dicari.
        $m->prependToPriorityList(before: SubstituteBindings::class, prepend: Middleware\SetWorkspace::class);
        $m->prependToPriorityList(before: SubstituteBindings::class, prepend: Middleware\ApiToken::class);
        $m->trustProxies(at: env('TRUSTED_PROXIES', '127.0.0.1'));
        $m->redirectGuestsTo(fn () => route('login'));
        $m->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $r) => $r->is('api/*', 'mcp') || $r->expectsJson());
        $exceptions->dontFlash(['password', 'password_confirmation', 'credentials', 'secrets']);
    })->create();
