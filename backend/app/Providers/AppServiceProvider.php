<?php

namespace App\Providers;

use App\Services\Geo\GoogleRoutesEstimator;
use App\Services\Geo\RouteEstimator;
use App\Services\Geo\StraightLineEstimator;
use App\Services\Otp\LogOtpSender;
use App\Services\Otp\OtpSender;
use App\Services\PhoneNumber;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RouteEstimator::class, function () {
            $key = config('rides.google_maps_key');

            return $key
                ? new GoogleRoutesEstimator($key, new StraightLineEstimator)
                : new StraightLineEstimator;
        });

        // Swap for a real SMS provider (e.g. InforU, 019, Twilio) in production.
        $this->app->bind(OtpSender::class, LogOtpSender::class);
    }

    public function boot(): void
    {
        // Per phone, keyed on the normalized number so different spellings share one limit.
        RateLimiter::for('otp', fn (Request $request) => [
            Limit::perMinute(5)->by('ip:'.$request->ip()),
            Limit::perHour(10)->by('phone:'.(PhoneNumber::normalize((string) $request->input('phone')) ?? 'invalid')),
            Limit::perDay(20)->by('phone-day:'.(PhoneNumber::normalize((string) $request->input('phone')) ?? 'invalid')),
        ]);

        // Every signed-in API call, per user.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(180)->by('user:'.($request->user()?->id ?? $request->ip())));
    }
}
