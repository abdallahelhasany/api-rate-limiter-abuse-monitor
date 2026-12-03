<?php

namespace App\Providers;

use App\Services\RateLimiting\Contracts\CounterStore;
use App\Services\RateLimiting\DatabaseCounterStore;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CounterStore::class, DatabaseCounterStore::class);
    }

    public function boot(): void
    {
        //
    }
}
