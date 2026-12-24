<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\Workspace;
use App\Services\AppPush;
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

        return view('operator.index', ['rows' => $rows, 'use' => $use, 'plans' => Plan::orderBy('price')->get(), 'push' => ['fcm' => ($c = AppPush::config())['fcm']['project_id'] ?? null, 'apns' => $c['apns']['bundle'] ?? null]]);
    }

    /** Kunci Firebase dan Apple untuk aplikasi HP. Berlaku untuk semua bisnis di server ini. */
    public function push(Request $r)
    {
        $this->guard($r);
        if ($r->boolean('uji')) {
            abort_unless(AppPush::reachable($r->user()->id), 422, 'HP Anda belum terdaftar. Buka aplikasi HP dengan akun ini dan izinkan notifikasi, lalu coba lagi.');
            AppPush::send([$r->user()->id], ['kind' => 'kabar', 'title' => 'Notifikasi uji', 'body' => 'Bila Anda membaca ini di HP, notifikasi seketika sudah jalan.']);

            return $this->done('Notifikasi uji dikirim. Biasanya sampai dalam beberapa detik.');
        }
        $d = $r->validate(['fcm_app' => 'nullable|file|max:200', 'fcm_server' => 'nullable|file|max:50', 'apns_key' => 'nullable|file|max:20', 'apns_key_id' => 'required_with:apns_key|nullable|alpha_num|max:20', 'apns_team' => 'required_with:apns_key|nullable|alpha_num|max:20', 'apns_bundle' => 'required_with:apns_key|nullable|string|max:150']);
        $new = [];
        try {
            isset($d['fcm_app']) && $new['app'] = AppPush::readApp((string) $r->file('fcm_app')->get());
            isset($d['fcm_server']) && $new['fcm'] = AppPush::readServer((string) $r->file('fcm_server')->get());
            isset($d['apns_key']) && $new['apns'] = AppPush::readApple((string) $r->file('apns_key')->get(), $d['apns_key_id'], $d['apns_team'], $d['apns_bundle']);
        } catch (\RuntimeException $e) {
            abort(422, $e->getMessage());
        }
        $all = $new + AppPush::config();
        abort_if(isset($all['fcm']) !== isset($all['app']), 422, 'Unggah kedua berkas Firebase: google-services.json dan kunci akun layanan.');
        abort_if(isset($all['fcm']) && $all['fcm']['project_id'] !== $all['app']['project_id'], 422, 'Kedua berkas Firebase berasal dari proyek yang berbeda.');
        abort_unless($new, 422, 'Pilih berkasnya dulu.');
        AppPush::save($new);
        Audit::log('ubah', $r->user(), 'Mengubah kunci notifikasi aplikasi HP');

        return $this->done('Kunci notifikasi disimpan. Buka ulang aplikasi HP supaya terdaftar.');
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
