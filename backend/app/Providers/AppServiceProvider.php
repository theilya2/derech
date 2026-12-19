<?php

namespace App\Providers;

use App\Events\RideBidRequested;
use App\Events\RideBidsChanged;
use App\Events\RideOffered;
use App\Events\RideUpdated;
use App\Listeners\SendRidePushes;
use App\Services\Geo\GoogleRoutesEstimator;
use App\Services\Geo\RouteEstimator;
use App\Services\Geo\StraightLineEstimator;
use App\Services\Otp\LogOtpSender;
use App\Services\Otp\OtpSender;
use App\Services\PhoneNumber;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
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
        // Phone notifications for ride events (see SendRidePushes).
        Event::listen(RideBidRequested::class, [SendRidePushes::class, 'bidRequested']);
        Event::listen(RideOffered::class, [SendRidePushes::class, 'offered']);
        Event::listen(RideBidsChanged::class, [SendRidePushes::class, 'bidsChanged']);
        Event::listen(RideUpdated::class, [SendRidePushes::class, 'updated']);

        // Password guessing: per client address and per phone (every spelling of a number counts as one).
        $phoneKey = fn (Request $request) => PhoneNumber::normalize((string) $request->input('phone')) ?? 'user:'.$request->user()?->id;
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(20)->by('ip:'.$request->ip()),
            Limit::perMinutes(15, 10)->by('phone:'.$phoneKey($request)),
            Limit::perDay(50)->by('phone-day:'.$phoneKey($request)),
        ]);
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perHour(20)->by('ip:'.$request->ip()),
            Limit::perHour(5)->by('phone:'.$phoneKey($request)),
        ]);

        // Every signed-in API call, per user.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(180)->by('user:'.($request->user()?->id ?? $request->ip())));
    }
}
