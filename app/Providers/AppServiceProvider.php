<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('contacts', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('quote-requests', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('reviews-read', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('reviews-submit', fn (Request $request) => Limit::perMinutes(10, 3)->by($request->ip()));

        RateLimiter::for('affiliate-redirect', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('affiliate-web-redirect', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('affiliate-resolve', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));

        RateLimiter::for('sslcommerz-ipn', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('sslcommerz-callback-success', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('sslcommerz-callback-fail', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('sslcommerz-callback-cancel', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('sslcommerz-checkout', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
        RateLimiter::for('sslcommerz-order-status', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        RateLimiter::for('email-verify', fn (Request $request) => Limit::perMinute(6)->by($request->ip()));
        RateLimiter::for('email-verification-send', fn (Request $request) => Limit::perMinute(6)->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
        RateLimiter::for('forgot-password', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
    }
}
