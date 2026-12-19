<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DriverController;
use App\Http\Controllers\Api\PushTokenController;
use App\Http\Controllers\Api\RideController;
use App\Http\Middleware\EnsureNotBlocked;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware(['auth:sanctum', EnsureNotBlocked::class, 'throttle:api'])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::patch('me', [AuthController::class, 'update']);
        Route::post('me/password', [AuthController::class, 'changePassword'])->middleware('throttle:login');
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('push-token', [PushTokenController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('push-token', [PushTokenController::class, 'destroy']);

        // Passenger
        Route::post('rides/estimate', [RideController::class, 'estimate'])->middleware('throttle:30,1');
        Route::get('rides/current', [RideController::class, 'current']);
        Route::get('rides', [RideController::class, 'index']);
        Route::get('rides/upcoming', [RideController::class, 'upcoming']);
        Route::post('rides', [RideController::class, 'store'])->middleware('throttle:10,1');
        Route::get('rides/{ride}', [RideController::class, 'show']);
        Route::post('rides/{ride}/cancel', [RideController::class, 'cancel']);
        Route::post('rides/{ride}/rate', [RideController::class, 'rate']);
        Route::get('rides/{ride}/bids', [RideController::class, 'bids']);
        Route::post('rides/{ride}/bids/{bid}/accept', [RideController::class, 'chooseBid']);

        // Driver
        Route::post('driver/apply', [DriverController::class, 'apply'])->middleware('throttle:10,60');
        Route::prefix('driver')->group(function () {
            Route::get('me', [DriverController::class, 'me']);
            Route::post('online', [DriverController::class, 'setOnline']);
            Route::post('preferences', [DriverController::class, 'preferences']);
            Route::post('location', [DriverController::class, 'updateLocation'])->middleware('throttle:120,1');
            Route::get('offer', [DriverController::class, 'offer']);
            Route::get('open-rides', [DriverController::class, 'openRides']);
            Route::get('rides/scheduled', [DriverController::class, 'scheduled']);
            Route::post('rides/{ride}/bid', [DriverController::class, 'bid']);
            Route::get('rides/current', [DriverController::class, 'current']);
            Route::get('rides', [DriverController::class, 'history']);
            Route::get('earnings', [DriverController::class, 'earnings']);
            Route::get('billing', [DriverController::class, 'billing']);
            Route::post('rides/{ride}/accept', [DriverController::class, 'accept']);
            Route::post('rides/{ride}/decline', [DriverController::class, 'decline']);
            Route::post('rides/{ride}/status', [DriverController::class, 'advance']);
            Route::post('rides/{ride}/cancel', [DriverController::class, 'cancel']);
            Route::post('rides/{ride}/rate', [DriverController::class, 'rate']);
        });
    });
});
