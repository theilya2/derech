<?php

use App\Models\Ride;
use Illuminate\Support\Facades\Broadcast;

// Passenger and assigned driver of a ride.
Broadcast::channel('rides.{rideId}', function ($user, int $rideId) {
    $ride = Ride::find($rideId);

    return $ride && ($ride->passenger_id === $user->id || ($ride->driver_id && $ride->driver_id === $user->driver?->id));
});

// A driver's private channel for ride offers.
Broadcast::channel('drivers.{driverId}', fn ($user, int $driverId) => $user->driver?->id === $driverId);
