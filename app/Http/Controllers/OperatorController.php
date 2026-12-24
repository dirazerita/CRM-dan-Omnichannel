<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\Workspace;
use App\Services\Subscriptions;
use App\Support\Audit;
use App\Support\Quota;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** Halaman pemilik pemasangan: paket dan ruang kerja semua penyewa. Isi data penyewa tidak ditampilkan. */
class OperatorController extends Controller
{
    private function guard(Request $r): void
    {
        abort_unless($r->user()->is_operator, 403, 'Halaman ini hanya untuk pemilik server aplikasi.');
    }

    public function index(Request $r)
    {
        $this->guard($r);
        $rows = Workspace::orderBy('name')->paginate(40);
        $use = [];
        foreach ($rows as $w) {
            $use[$w->id] = Tenant::run($w, fn () => collect(Quota::LIMITS)->map(fn ($l, $k) => Quota::used($k))->all());
        }

        return view('operator.index', ['rows' => $rows, 'use' => $use, 'plans' => Plan::orderBy('price')->get()]);
    }

    public function savePlan(Request $r, ?Plan $plan = null)
    {
        $this->guard($r);
        $d = $r->validate(['name' => 'required|string|max:80', 'price' => 'required|numeric|min:0', 'unit' => 'required|in:month,year', 'is_active' => 'boolean', 'limits' => 'array', 'limits.*' => 'nullable|integer|min:0']);
        $d['limits'] = collect(Quota::LIMITS)->map(fn ($l, $k) => isset($d['limits'][$k]) ? (int) $d['limits'][$k] : null)->all();
        $d['is_active'] = $r->boolean('is_active');
        $plan?->exists ? $plan->update($d) : Plan::create($d);

        return $this->done('Paket disimpan');
    }

    public function deletePlan(Request $r, Plan $plan)
    {
        $this->guard($r);
        abort_if(Workspace::where('plan_id', $plan->id)->exists(), 422, 'Paket ini masih dipakai. Pindahkan ruang kerjanya dulu.');
        $plan->delete();

        return $this->done('Paket dihapus');
    }

    public function assign(Request $r, Workspace $workspace)
    {
        $this->guard($r);
        $d = $r->validate(['plan_id' => 'nullable|exists:plans,id', 'plan_until' => 'nullable|date', 'bill' => 'boolean']);
        $workspace->update(['plan_id' => $d['plan_id'] ?? null, 'plan_until' => ! empty($d['plan_id']) ? $d['plan_until'] ?? null : null]);
        Audit::log('ubah', $workspace, 'Mengubah paket '.$workspace->name);
        if (! empty($d['plan_id']) && $r->boolean('bill')) {
            abort_if($workspace->id === Tenant::id(), 422, 'Ruang kerja Anda sendiri tidak perlu ditagih.');
            $s = Subscriptions::forWorkspace($workspace, Plan::find($d['plan_id']));

            return redirect()->route('subscriptions.index')->with('ok', 'Paket dipasang. Tagihan untuk '.$workspace->name.' terbit lewat langganan '.$s->name);
        }

        return $this->done('Paket '.$workspace->name.' disimpan');
    }
}
