<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\URL;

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
        if (app()->isProduction()) {
            URL::forceScheme('https');
        }
        Paginator::useBootstrapFive();
        RateLimiter::for('admin-login', fn (Request $request): Limit => Limit::perMinute(20)->by((string) $request->ip()));
        RateLimiter::for('admin-mfa', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));
        RateLimiter::for('license-activate', function (Request $request): Limit {
            $scope = (string) $request->header('X-Instance-Id').'|'.(string) $request->ip();
            return Limit::perMinute(20)->by(hash_hmac('sha256', $scope, (string) config('license.rate_limit_pepper')));
        });

        RateLimiter::for('license-api', function (Request $request): Limit {
            return Limit::perMinute(240)->by((string) $request->header('X-Instance-Id'));
        });
    }
}
