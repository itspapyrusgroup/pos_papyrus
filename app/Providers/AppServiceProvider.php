<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Pagination\Paginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('sync-api', function (Request $request) {
            $maxPerMinute = max(1, (int) config('sync.rate_limit_per_minute', 60));

            return [
                Limit::perMinute($maxPerMinute)->by((string) $request->ip()),
            ];
        });

        RateLimiter::for('api-klien', function (Request $request) {
            $klien = $request->attributes->get('api_klien');

            return Limit::perMinute(max(1, (int) config('sync.api_klien_rate_limit', 120)))->by($klien ? 'klien:' . $klien->id : (string) $request->ip());
        });

        Paginator::useBootstrapFive();
    }
}
