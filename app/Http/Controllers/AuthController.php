<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Setup;
use App\Support\Audit;
use App\Support\Tenant;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as Rule;

class AuthController extends Controller
{
    public function login()
    {
        return view('auth.login', ['demo' => config('omni.demo_login') && Workspace::where('is_demo', true)->exists(), 'open' => config('omni.registration') || ! User::exists()]);
    }

    public function attempt(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = 'masuk:'.mb_strtolower($d['email']).'|'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 6)) {
            return back()->withInput($r->only('email'))->withErrors(['email' => 'Terlalu banyak percobaan. Coba lagi dalam '.ceil(RateLimiter::availableIn($key) / 60).' menit.']);
        }
        $u = User::where('email', mb_strtolower($d['email']))->first();
        if (! $u || ! Hash::check($d['password'], $u->password)) {
            RateLimiter::hit($key, 600);

            return back()->withInput($r->only('email'))->withErrors(['email' => 'Email atau kata sandi salah.']);
        }
        RateLimiter::clear($key);
        if ($u->two_factor_enabled_at) {
            $r->session()->put(['2fa' => $u->id, '2fa_remember' => $r->boolean('remember')]);

            return redirect()->route('2fa');
        }

        return $this->enter($r, $u, $r->boolean('remember'));
    }

    private function enter(Request $r, User $u, bool $remember)
    {
        Auth::login($u, $remember);
        $r->session()->regenerate();
        if ($u->current_workspace_id && ($ws = Workspace::find($u->current_workspace_id))) {
            Tenant::run($ws, fn () => Audit::log('login', $u, $u->name.' masuk'));
        }

        return redirect()->intended(route('dashboard'));
    }

    public function challenge(Request $r)
    {
        return $r->session()->has('2fa') ? view('auth.code') : redirect()->route('login');
    }

    public function verify(Request $r)
    {
        $u = User::find($r->session()->get('2fa'));
        if (! $u) {
            return redirect()->route('login');
        }
        if (! Totp::check((string) $u->two_factor_secret, (string) $r->input('code'))) {
            return back()->withErrors(['code' => 'Kode salah atau sudah kedaluwarsa.']);
        }
        $remember = (bool) $r->session()->pull('2fa_remember');
        $r->session()->forget('2fa');

        return $this->enter($r, $u, $remember);
    }

    public function register()
    {
        abort_unless(config('omni.registration') || ! User::exists(), 404);

        return view('auth.register');
    }

    public function store(Request $r)
    {
        abort_unless(config('omni.registration') || ! User::exists(), 404);
        $d = $r->validate(['name' => 'required|string|max:100', 'business' => 'required|string|max:100', 'email' => 'required|email|max:190|unique:users', 'password' => ['required', 'confirmed', Rule::min(8)->letters()->numbers()]]);
        $u = User::create(['name' => $d['name'], 'email' => mb_strtolower($d['email']), 'password' => $d['password']]);
        if (User::count() === 1) {
            $u->forceFill(['is_operator' => true])->save();
        }
        Setup::workspace($d['business'], $u);

        return $this->enter($r, $u->fresh(), false);
    }

    public function forgot()
    {
        return view('auth.forgot');
    }

    public function sendLink(Request $r)
    {
        $r->validate(['email' => 'required|email']);
        try {
            Password::sendResetLink(['email' => mb_strtolower($r->input('email'))]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['email' => 'Email belum bisa dikirim dari server ini. Minta admin mengatur ulang sandi Anda.']);
        }

        return back()->with('ok', 'Bila email itu terdaftar, tautan untuk mengatur ulang sandi sudah dikirim.');
    }

    public function reset(Request $r, string $token)
    {
        return view('auth.reset', ['token' => $token, 'email' => $r->query('email')]);
    }

    public function update(Request $r)
    {
        $r->validate(['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'confirmed', Rule::min(8)->letters()->numbers()]]);
        $s = Password::reset($r->only('email', 'password', 'password_confirmation', 'token'), fn (User $u, string $p) => $u->forceFill(['password' => $p, 'remember_token' => Str::random(60)])->save());

        return $s === Password::PASSWORD_RESET ? redirect()->route('login')->with('ok', 'Kata sandi sudah diganti. Silakan masuk.') : back()->withErrors(['email' => 'Tautan ini tidak berlaku atau sudah kedaluwarsa.']);
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect()->route('login');
    }
}
