<?php

namespace App\Http\Middleware;

use App\Models\SitePage;
use App\Models\Workspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Domain sendiri untuk situs bisnis: alamat pendek di domain itu diterjemahkan ke /situs/{bisnis}. */
class SiteDomain
{
    public function handle(Request $r, Closure $next)
    {
        $host = $r->getHost();
        if ($host === parse_url((string) config('app.url'), PHP_URL_HOST) || ! $r->isMethodSafe()) {
            return $next($r);
        }
        $slug = Cache::remember('situs-domain:'.sha1($host), 60, fn () => Workspace::where('site_domain', $host)->value('slug') ?? '');
        if ($slug === '') {
            return $next($r);
        }
        $path = trim($r->path(), '/');
        // Halaman masuk dan aplikasi tetap di alamat aslinya.
        if (preg_match('~^(app|masuk|daftar|lupa|kode|atur-ulang)(/|$)~', $path)) {
            return redirect()->away(rtrim((string) config('app.url'), '/').'/'.$path);
        }
        $first = explode('/', $path)[0];
        if ($path === '' || in_array($first, ['blog', 'sitemap.xml'], true) || (! str_contains($path, '/') && SitePage::withoutGlobalScope('workspace')->where('type', 'landing')->where('slug', $first)->whereIn('workspace_id', Workspace::where('slug', $slug)->select('id'))->exists())) {
            $q = $r->getQueryString();
            $r->server->set('REQUEST_URI', '/situs/'.$slug.($path !== '' ? '/'.$path : '').($q ? '?'.$q : ''));
            $r->initialize($r->query->all(), $r->request->all(), $r->attributes->all(), $r->cookies->all(), $r->files->all(), $r->server->all(), $r->getContent());
        }

        return $next($r);
    }
}
