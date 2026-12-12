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
        // Named limiters: unnamed `throttle:N,1` limiters share one counter
        // per user/IP across routes in Laravel 12, so the intended per-route
        // limits (e.g. 8/min document operations) were exhausted by unrelated
        // authenticated calls. Each named limiter keeps its own counter.
        $byUserOrIp = fn (Request $request) => $request->user()?->id ?: $request->ip();
        $byIp = fn (Request $request) => $request->ip();

        RateLimiter::for('api-public', fn (Request $request) => Limit::perMinute(60)->by($byIp($request)));
        RateLimiter::for('api-authenticated', fn (Request $request) => Limit::perMinute(60)->by($byUserOrIp($request)));
        RateLimiter::for('auth-login', fn (Request $request) => Limit::perMinute(5)->by($byIp($request)));
        RateLimiter::for('auth-register', fn (Request $request) => Limit::perMinute(5)->by($byIp($request)));
        RateLimiter::for('admin-login', fn (Request $request) => Limit::perMinute(5)->by($byIp($request)));
        RateLimiter::for('partner-login', fn (Request $request) => Limit::perMinute(5)->by($byIp($request)));
        RateLimiter::for('account-delete', fn (Request $request) => Limit::perMinute(5)->by($byUserOrIp($request)));
        RateLimiter::for('care-documents-write', fn (Request $request) => Limit::perMinute(8)->by($byUserOrIp($request)));
        RateLimiter::for('care-documents-read', fn (Request $request) => Limit::perMinute(8)->by($byUserOrIp($request)));
        RateLimiter::for('pharmacy-requests-write', fn (Request $request) => Limit::perMinute(8)->by($byUserOrIp($request)));
        RateLimiter::for('care-shares-write', fn (Request $request) => Limit::perMinute(5)->by($byUserOrIp($request)));
        RateLimiter::for('ops-write', fn (Request $request) => Limit::perMinute(12)->by($byUserOrIp($request)));
        RateLimiter::for('pilot-grant', fn (Request $request) => Limit::perMinute(10)->by($byUserOrIp($request)));
    }
}
