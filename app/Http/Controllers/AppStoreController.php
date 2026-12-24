<?php

namespace App\Http\Controllers;

use App\Integrations\Catalog;
use App\Integrations\Sender;
use App\Integrations\Shops;
use App\Models\AppInstall;
use App\Services\EventBus;
use App\Support\Audit;
use App\Support\Tenant;
use Illuminate\Http\Request;

class AppStoreController extends Controller
{
    public function index()
    {
        return view('apps.index', ['groups' => collect(Catalog::all())->groupBy('group', true), 'on' => AppInstall::get()->keyBy('app')]);
    }

    private function app(string $key): array
    {
        return Catalog::get($key) ?? abort(404);
    }

    public function show(string $key)
    {
        return view('apps.show', ['key' => $key, 'a' => $this->app($key), 'x' => AppInstall::where('app', $key)->first(), 'events' => EventBus::EVENTS]);
    }

    public function save(Request $r, string $key)
    {
        $a = $this->app($key);
        $x = AppInstall::firstOrNew(['app' => $key]);
        $rules = ['events' => 'nullable|array', 'events.*' => 'in:'.implode(',', array_keys(EventBus::EVENTS)), 'is_active' => 'boolean', 'sync_stock' => 'boolean'];
        foreach ($a['fields'] as [$k, , $t, $need]) {
            $has = $t === 'secret' && filled($x->secrets[$k] ?? null);
            $rules['f.'.$k] = ($need && ! $has ? 'required' : 'nullable').'|string|max:1000'.($t === 'url' || $k === 'url' ? '|url:https' : '');
        }
        $d = $r->validate($rules, ['f.*.url' => 'Alamat harus diawali https://'], collect($a['fields'])->mapWithKeys(fn ($f) => ['f.'.$f[0] => mb_strtolower($f[1])])->all());
        abort_if($a['kind'] === 'event' && empty($d['events']), 422, 'Pilih paling sedikit satu kejadian.');
        $set = $x->settings ?? [];
        $sec = $x->secrets ?? [];
        foreach ($a['fields'] as [$k, , $t]) {
            $v = trim((string) ($d['f'][$k] ?? ''));
            if ($t !== 'secret') {
                $set[$k] = $v;
            } elseif ($v !== '') {
                $sec[$k] = $v;
            }
        }
        $set['sync_stock'] = $r->boolean('sync_stock');
        $x->fill(['settings' => $set, 'secrets' => $sec, 'events' => $d['events'] ?? [], 'is_active' => $r->boolean('is_active')])->save();
        Audit::log('ubah', $x, 'Mengatur aplikasi '.$a['name']);

        return $this->done($a['name'].' disimpan');
    }

    public function act(Request $r, string $key)
    {
        $a = $this->app($key);
        $x = AppInstall::where('app', $key)->firstOrFail();
        switch ($r->validate(['do' => 'required|in:test,products,orders,chat'])['do']) {
            case 'test':
                abort_unless($a['kind'] === 'event', 422);
                $ok = Sender::deliver($x, ['event' => $x->events[0] ?? 'contact.created', 'at' => now()->toIso8601String(), 'workspace_id' => Tenant::id(), 'test' => true, 'contact' => ['id' => 0, 'name' => 'Percobaan CRM', 'phone' => '628000000000', 'email' => 'percobaan@example.com'], 'data' => ['Keterangan' => 'Ini pesan percobaan dari '.Tenant::get()->name]]);

                return $ok ? $this->done('Percobaan terkirim. Periksa di '.$a['name'].'.') : back()->with('gagal', $x->fresh()->last_error);
            case 'products':
                abort_unless($a['kind'] === 'shop', 422);
                @set_time_limit(300);
                try {
                    $n = Shops::products($x);
                } catch (\RuntimeException|\Illuminate\Http\Client\ConnectionException $e) {
                    return back()->with('gagal', $e->getMessage());
                }

                return $this->done("{$n['new']} produk baru, {$n['linked']} SKU terpasang".($n['skipped'] ? ", {$n['skipped']} dilewati karena tidak punya SKU" : ''));
            case 'chat':
                abort_unless($a['kind'] === 'embed', 422);

                return redirect()->route('inbox.blibli');
            default:
                abort_unless($a['kind'] === 'shop', 422);
                try {
                    $n = Shops::orders($x);
                } catch (\RuntimeException|\Illuminate\Http\Client\ConnectionException $e) {
                    return back()->with('gagal', $e->getMessage());
                }

                return $this->done($n.' pesanan diperiksa');
        }
    }

    public function destroy(string $key)
    {
        $x = AppInstall::where('app', $key)->firstOrFail();
        Audit::log('hapus', $x, 'Melepas aplikasi '.$this->app($key)['name']);
        $x->delete();

        return redirect()->route('apps.index')->with('ok', 'Aplikasi dilepas dan kuncinya dihapus');
    }
}
