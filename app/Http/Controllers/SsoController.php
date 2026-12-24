<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use App\Support\Oidc;
use App\Support\Quota;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class SsoController extends Controller
{
    private function client(Workspace $w): Oidc
    {
        Tenant::set($w);
        abort_unless($w->setting('sso.on') && $w->setting('sso.issuer') && $w->setting('sso.client_id') && Tenant::secret('sso.client_secret'), 404);

        return new Oidc((string) $w->setting('sso.issuer'), (string) $w->setting('sso.client_id'), (string) Tenant::secret('sso.client_secret'));
    }

    public function form(Request $r)
    {
        return $r->filled('bisnis') ? redirect()->route('sso.start', Str::slug((string) $r->query('bisnis')) ?: 'tidak-ada') : view('auth.sso');
    }

    public function start(Request $r, string $slug)
    {
        $w = Workspace::where('slug', $slug)->first();
        if (! $w || ! $w->setting('sso.on')) {
            return redirect()->route('sso')->with('gagal', 'Bisnis itu belum memakai SSO. Periksa lagi alamatnya, atau masuk dengan kata sandi.');
        }
        $s = ['ws' => $w->id, 'state' => Str::random(40), 'nonce' => Str::random(40), 'verifier' => Str::random(64), 'at' => time()];
        try {
            $to = $this->client($w)->authUrl(route('sso.callback'), $s['state'], $s['nonce'], $s['verifier']);
        } catch (\RuntimeException|\Illuminate\Http\Client\ConnectionException $e) {
            return redirect()->route('login')->with('gagal', $e->getMessage());
        }
        $r->session()->put('sso', $s);

        return redirect()->away($to);
    }

    public function callback(Request $r)
    {
        $s = $r->session()->pull('sso');
        if (! $s || $s['at'] < time() - 900 || ! hash_equals($s['state'], (string) $r->query('state')) || ! $r->filled('code')) {
            return redirect()->route('login')->with('gagal', $r->filled('error') ? 'Penyedia SSO membatalkan proses masuk.' : 'Sesi SSO tidak cocok atau sudah lewat. Coba lagi.');
        }
        $w = Workspace::findOrFail($s['ws']);
        $no = fn (string $t) => redirect()->route('login')->with('gagal', $t);
        try {
            $x = $this->client($w)->claims((string) $r->query('code'), route('sso.callback'), $s['nonce'], $s['verifier']);
        } catch (\RuntimeException|\Illuminate\Http\Client\ConnectionException $e) {
            report($e);

            return $no($e->getMessage());
        }
        $email = mb_strtolower(trim((string) ($x['email'] ?? $x['preferred_username'] ?? '')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || (isset($x['email_verified']) && ! filter_var($x['email_verified'], FILTER_VALIDATE_BOOL))) {
            return $no('Penyedia SSO tidak mengirim email yang sudah terverifikasi.');
        }
        $domains = array_filter(array_map(fn ($d) => mb_strtolower(trim($d, " @\t")), explode(',', (string) $w->setting('sso.domains'))));
        $inside = in_array(Str::after($email, '@'), $domains, true);
        if ($domains && ! $inside) {
            return $no('Email '.$email.' bukan dari domain perusahaan ini.');
        }
        $u = User::where('email', $email)->first();
        $m = $u?->membership($w->id);
        if ($m && ! $m->is_active) {
            return $no('Akun Anda dinonaktifkan. Hubungi admin.');
        }
        if (! $m) {
            // Tanpa daftar domain, siapa pun yang punya akun Google bisa masuk. Jadi akun baru hanya dibuat untuk domain yang terdaftar.
            if (! $w->setting('sso.auto') || ! $inside) {
                return $no('Email '.$email.' belum terdaftar sebagai anggota. Minta admin mengundang Anda.');
            }
            if ($why = Quota::block('members')) {
                return $no($why);
            }
            $u ??= User::create(['name' => Str::limit((string) ($x['name'] ?? Str::before($email, '@')), 100, ''), 'email' => $email, 'password' => Str::random(48)]);
            $role = Role::where('key', in_array($w->setting('sso.role'), ['agent', 'sales', 'viewer'], true) ? $w->setting('sso.role') : 'agent')->firstOrFail();
            $w->users()->attach($u->id, ['role_id' => $role->id]);
            $u->forgetMembership();
            Audit::log('tambah', $u, 'Anggota baru lewat SSO: '.$u->name);
        }
        Auth::login($u);
        $r->session()->regenerate();
        $r->session()->put('sso_ws', $w->id);
        $u->update(['current_workspace_id' => $w->id]);
        Audit::log('login', $u, $u->name.' masuk lewat SSO');

        return redirect()->intended(route('dashboard'));
    }
}
