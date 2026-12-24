<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Workspace;
use App\Omni\Media;
use App\Support\Audit;
use App\Support\BusinessHours;
use App\Support\Resources;
use App\Support\SettingSections;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

class SettingController extends Controller
{
    public function index()
    {
        $lists = [
            'Data dan label' => ['label', 'kolom', 'tahap', 'skor'], 'Tim dan layanan' => ['tim', 'balasan-cepat', 'makro', 'sla', 'survei', 'kriteria'],
            'Toko dan pemasaran' => ['voucher', 'tingkat', 'hadiah', 'layanan', 'rangkaian', 'tautan', 'target', 'biaya-iklan'],
        ];

        return view('settings.index', ['sections' => izin('settings.manage') ? SettingSections::all() : [], 'lists' => collect($lists)->map(fn ($keys) => collect($keys)->mapWithKeys(fn ($k) => [$k => Resources::get($k)])->filter(fn ($d) => $d && izin($d['can'])))->filter->isNotEmpty()]);
    }

    private function section(string $s): array
    {
        return SettingSections::all()[$s] ?? abort(404);
    }

    public function show(string $section)
    {
        $d = $this->section($section);
        $ws = Tenant::get();
        $val = collect($d['fields'])->mapWithKeys(function ($f) use ($ws) {
            [$k, , $type] = $f;
            $v = match (true) {
                str_starts_with($k, 'ws:') => $k === 'ws:logo' ? $ws->logoUrl() : $ws->{substr($k, 3)}, $type === 'secret' => (bool) Tenant::secret(substr($k, 7)), default => $ws->setting($k) ?? ($f[4]['default'] ?? null),
            };

            return [$k => $v];
        });

        return view('settings.show', ['key' => $section, 'd' => $d, 'val' => $val, 'hours' => BusinessHours::hours()]);
    }

    public function save(Request $r, string $section)
    {
        $d = $this->section($section);
        $ws = Tenant::get();
        $name = fn ($k) => str_replace([':', '.'], '__', $k);
        $x = $r->validate(collect($d['fields'])->mapWithKeys(fn ($f) => [$name($f[0]) => $f[3]])->all(), [], collect($d['fields'])->mapWithKeys(fn ($f) => [$name($f[0]) => $f[1]])->all());
        $set = $sec = [];
        foreach ($d['fields'] as $f) {
            [$k, , $type] = $f;
            $v = $x[$name($k)] ?? null;
            if ($k === 'ws:logo') {
                if ($r->hasFile($name($k))) {
                    $ws->logo_path = Media::upload($r->file($name($k)), $ws->id)['path'];
                }
            } elseif (str_starts_with($k, 'ws:')) {
                $ws->{substr($k, 3)} = $v;
            } elseif ($type === 'secret') {
                if (filled($v)) {
                    $sec[substr($k, 7)] = trim($v);
                } elseif ($r->boolean('hapus__'.$name($k))) {
                    $sec[substr($k, 7)] = null;
                }
            } else {
                $set[$k] = $type === 'check' ? $r->boolean($name($k)) : ($type === 'number' && $v !== null ? $v + 0 : $v);
            }
        }
        if ($section === 'bisnis') {
            abort_if(Workspace::where('slug', $ws->slug)->where('id', '!=', $ws->id)->exists(), 422, 'Alamat itu sudah dipakai bisnis lain.');
            $ws->save();
        }
        if ($section === 'jam') {
            $h = $r->validate(['jam' => 'required|array', 'jam.*.from' => 'required|date_format:H:i', 'jam.*.to' => 'required|date_format:H:i'])['jam'];
            $set['business_hours'] = collect(range(1, 7))->mapWithKeys(fn ($i) => [$i => ['open' => (bool) $r->input("jam.{$i}.open"), 'from' => $h[$i]['from'] ?? '08:00', 'to' => $h[$i]['to'] ?? '17:00']])->all();
        }
        if ($section === 'keamanan' && filled($set['security.ip_allow'])) {
            $list = array_filter(preg_split('/[\s,]+/', $set['security.ip_allow']));
            foreach ($list as $ip) {
                abort_unless(filter_var(explode('/', $ip)[0], FILTER_VALIDATE_IP), 422, $ip.' bukan alamat IP yang benar.');
            }
            abort_unless(IpUtils::checkIp($r->ip(), $list), 422, 'Alamat Anda sekarang ('.$r->ip().') tidak ada di daftar, jadi Anda akan terkunci. Tambahkan dulu.');
        }
        if ($set) {
            $ws->putSettings($set);
        }
        if ($sec) {
            $ws->putSecrets($sec);
        }
        Audit::log('ubah', $ws, 'Mengubah pengaturan '.$d['title'], array_fill_keys(array_merge(array_keys($set), array_keys($sec)), 'diubah'));

        return $this->done('Pengaturan disimpan');
    }

    public function audit(Request $r)
    {
        return view('settings.audit', ['rows' => AuditLog::with('user')->when($r->query('siapa'), fn ($q, $v) => $q->where('user_id', $v))->when($r->query('q'), fn ($q, $v) => $q->where('description', 'like', "%{$v}%"))->latest('id')->paginate(50)->withQueryString(), 'people' => $this->people()]);
    }
}
