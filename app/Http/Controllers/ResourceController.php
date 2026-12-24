<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\Meta;
use App\Support\Resources;
use Illuminate\Http\Request;

class ResourceController extends Controller
{
    private function def(string $key): array
    {
        $d = Resources::get($key);
        abort_unless($d, 404);
        abort_unless(izin($d['can']), 403, 'Peran Anda tidak punya izin untuk halaman ini.');

        return $d;
    }

    private function query(array $d)
    {
        $q = $d['model']::query();
        if (isset($d['scope'])) {
            $d['scope']($q);
        }

        return $q;
    }

    public function index(string $resource)
    {
        $d = $this->def($resource);
        $rows = $this->query($d)->when($d['with'] ?? null, fn ($q, $w) => $q->with($w))->orderBy($d['order'])->orderBy('id')->paginate(50);
        $types = array_column($d['fields'], 2);
        $edit = collect($rows->items())->mapWithKeys(fn ($r) => [$r->id => collect($d['fields'])->mapWithKeys(function ($f) use ($r) {
            $v = isset($f[4]['value']) ? $f[4]['value']($r) : $r->{$f[0]};

            return [$f[0] => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : ($f[2] === 'number' && $v !== null ? (float) $v : (is_bool($v) ? $v : ($v ?? ($f[2] === 'checks' ? [] : ''))))];
        })->all() + ['id' => $r->id]]);

        return view('kelola.index', ['key' => $resource, 'd' => $d, 'rows' => $rows, 'edit' => $edit, 'meta' => in_array('actions', $types, true) ? Meta::automation() : null,
            'blank' => collect($d['fields'])->mapWithKeys(fn ($f) => [$f[0] => match ($f[2]) {
                'checks', 'actions', 'steps' => [], 'check' => (bool) ($f[4]['default'] ?? false), 'color' => '#0b6b53', 'select' => $f[4]['default'] ?? array_key_first($f[4]['options']), 'month' => now(tz())->format('Y-m'), default => $f[4]['default'] ?? '',
            }])->all() + ['id' => null]]);
    }

    public function save(Request $r, string $resource, ?int $id = null)
    {
        $d = $this->def($resource);
        $row = $id ? $this->query($d)->findOrFail($id) : new $d['model'];
        $rules = [];
        foreach ($d['fields'] as $f) {
            $rules[$f[0]] = $f[2] === 'color' ? ['required', 'regex:/^#[0-9a-f]{6}$/i'] : $f[3];
        }
        $v = $r->validate($rules, [], collect($d['fields'])->mapWithKeys(fn ($f) => [$f[0] => mb_strtolower($f[1])])->all());
        foreach ($d['fields'] as $f) {
            if ($f[2] === 'checks') {
                $v[$f[0]] ??= [];
            }
            if ($f[0] === 'position') {
                $v['position'] = $v['position'] ?? ($row->position ?? $d['model']::count());
            }
        }
        if (isset($d['before'])) {
            $v = $d['before']($v, $row);
        }
        $row->fill(collect($v)->except($d['skip'] ?? [])->all())->save();
        if (isset($d['after'])) {
            $d['after']($row, $v);
        }
        Audit::log($id ? 'ubah' : 'tambah', $row, ucfirst($d['one']).' '.($row->name ?? $row->label ?? $row->title ?? '#'.$row->id));

        return $this->done(ucfirst($d['one']).' disimpan');
    }

    public function destroy(string $resource, int $id)
    {
        $d = $this->def($resource);
        $row = $this->query($d)->findOrFail($id);
        if ($row instanceof \App\Models\LifecycleStage && $row->contacts()->exists()) {
            return back()->with('gagal', 'Tahap ini masih dipakai kontak. Pindahkan dulu kontaknya.');
        }
        Audit::log('hapus', $row, 'Menghapus '.$d['one'].' '.($row->name ?? $row->label ?? $row->title ?? ''));
        $row->delete();

        return $this->done(ucfirst($d['one']).' dihapus');
    }
}
