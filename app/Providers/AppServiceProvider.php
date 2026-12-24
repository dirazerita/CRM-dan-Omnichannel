<?php

namespace App\Providers;

use App\Models;
use Illuminate\Database\Eloquent\Relations\Relation;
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
        Paginator::defaultView('components.pagination');
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
