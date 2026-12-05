<?php

namespace App\Providers;

use App\Services\Geo\GoogleRoutesEstimator;
use App\Services\Geo\RouteEstimator;
use App\Services\Geo\StraightLineEstimator;
use App\Services\Otp\LogOtpSender;
use App\Services\Otp\OtpSender;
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
        RateLimiter::for('otp', fn (Request $request) => [
            Limit::perMinute(5)->by($request->ip()),
            Limit::perHour(10)->by((string) ($request->input('email') ?: $request->input('phone'))),
        ]);
    }
}
