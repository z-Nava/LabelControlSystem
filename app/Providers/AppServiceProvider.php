<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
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
        RateLimiter::for('rating-sso-exchange', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('rating-sso-status', fn (Request $request) => Limit::perMinute(600)->by($request->ip()));
        RateLimiter::for('rating-sso-authorize', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?? $request->ip()));
    }
}
