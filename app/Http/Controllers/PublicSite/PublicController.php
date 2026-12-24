<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;

abstract class PublicController extends Controller
{
    protected function shop(string $slug): Workspace
    {
        $w = Workspace::where('slug', $slug)->firstOrFail();
        Tenant::set($w);

        return $w;
    }

    /**
     * Cari baris lewat token rahasianya, lalu pasang ruang kerja pemiliknya.
     *
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @return T
     */
    protected function find(string $class, string $token, string $column = 'token'): Model
    {
        abort_if($token === '', 404);
        $m = $class::withoutGlobalScope('workspace')->where($column, $token)->firstOrFail();
        Tenant::set(Workspace::findOrFail($m->workspace_id));

        return $m;
    }
}
