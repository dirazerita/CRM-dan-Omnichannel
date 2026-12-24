<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function show(Request $r)
    {
        $u = $r->user();
        $secret = null;
        if (! $u->two_factor_enabled_at) {
            $secret = $r->session()->get('totp') ?: Totp::secret();
            $r->session()->put('totp', $secret);
        }

        return view('app.profile', ['u' => $u, 'secret' => $secret, 'otp' => $secret ? Totp::url($secret, $u->email) : null]);
    }

    public function update(Request $r)
    {
        $u = $r->user();
        $d = $r->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:190|unique:users,email,'.$u->id, 'phone' => 'nullable|string|max:30', 'job_title' => 'nullable|string|max:100', 'signature' => 'nullable|string|max:1000', 'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048', 'undo' => 'nullable|integer|in:0,3,5,10']);
        if ($r->hasFile('avatar')) {
            $u->avatar_path = $r->file('avatar')->store('avatar', 'public');
        }
        $u->fill(collect($d)->except('avatar', 'undo')->all());
        $u->preferences = array_merge($u->preferences ?? [], ['undo' => (int) ($d['undo'] ?? 0), 'auto_next' => $r->boolean('auto_next')]);
        $u->save();

        return $this->done('Profil disimpan');
    }

    public function password(Request $r)
    {
        $r->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()]], ['current_password.current_password' => 'Kata sandi sekarang salah.']);
        $r->user()->update(['password' => $r->input('password')]);
        auth()->logoutOtherDevices($r->input('password'));
        Audit::log('password', $r->user(), 'Mengganti kata sandi');

        return $this->done('Kata sandi diganti');
    }

    public function twoFactor(Request $r)
    {
        $u = $r->user();
        if ($u->two_factor_enabled_at) {
            $r->validate(['current_password' => 'required|current_password'], ['current_password.current_password' => 'Kata sandi salah.']);
            $u->forceFill(['two_factor_enabled_at' => null, 'two_factor_secret' => null])->save();
            Audit::log('2fa', $u, 'Mematikan verifikasi dua langkah');

            return $this->done('Verifikasi dua langkah dimatikan');
        }
        $secret = (string) $r->session()->get('totp');
        if (! $secret || ! Totp::check($secret, (string) $r->input('code'))) {
            return back()->withErrors(['code' => 'Kode salah. Pastikan jam ponsel Anda tepat.']);
        }
        $u->forceFill(['two_factor_secret' => $secret, 'two_factor_enabled_at' => now()])->save();
        $r->session()->forget('totp');
        Audit::log('2fa', $u, 'Menyalakan verifikasi dua langkah');

        return $this->done('Verifikasi dua langkah aktif');
    }

    /** Kode sekali pakai untuk masuk di aplikasi HP. Hanya sidik kodenya yang disimpan. */
    public function pair(Request $r)
    {
        // Tanpa huruf dan angka yang mirip, supaya mudah diketik.
        $code = collect(range(1, 10))->map(fn () => 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'[random_int(0, 30)])->implode('');
        \Illuminate\Support\Facades\Cache::put('sambung-hp:'.hash('sha256', $code), ['u' => $r->user()->id, 'w' => \App\Support\Tenant::id(), 'sso' => (bool) $r->session()->get('sso_ws')], 300);

        return ['code' => substr($code, 0, 5).'-'.substr($code, 5), 'link' => 'crmomni://sambung?'.http_build_query(['s' => url('/'), 'k' => $code])];
    }
}
