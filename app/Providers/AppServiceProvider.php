<?php

namespace App\Providers;

use App\Models;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Relation::enforceMorphMap([
            'user' => Models\User::class, 'contact' => Models\Contact::class, 'company' => Models\Company::class, 'deal' => Models\Deal::class,
            'conversation' => Models\Conversation::class, 'ticket' => Models\Ticket::class, 'order' => Models\Order::class,
        ]);
        TrustProxies::at(config('omni.trusted_proxies') === '*' ? '*' : array_map('trim', explode(',', (string) config('omni.trusted_proxies'))));
        Paginator::defaultView('components.pagination');
        ResetPassword::toMailUsing(fn ($user, string $token) => (new MailMessage)->subject('Atur ulang kata sandi '.config('app.name'))->greeting('Halo '.$user->name.',')
            ->line('Kami menerima permintaan untuk mengatur ulang kata sandi akun Anda.')->action('Buat kata sandi baru', route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->line('Tautan ini berlaku '.config('auth.passwords.users.expire').' menit. Kalau Anda tidak memintanya, abaikan saja email ini.')->salutation('Salam, '.config('app.name')));
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
