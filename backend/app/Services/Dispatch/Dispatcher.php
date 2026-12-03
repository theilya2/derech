<?php

namespace App\Services\Dispatch;

use App\Enums\RideStatus;
use App\Events\RideOffered;
use App\Events\RideUpdated;
use App\Models\Driver;
use App\Models\Ride;
use App\Services\Geo\Point;
use Illuminate\Support\Facades\DB;

/**
 * Offers a ride to one driver at a time, nearest first. A driver has
 * `rides.offer_timeout_s` seconds to accept; a decline or a timeout moves
 * the offer to the next nearest driver.
 */
class Dispatcher
{
    public function dispatch(Ride $ride): void
    {
        $declined = $ride->declined_driver_ids ?? [];

        if (count($declined) >= (int) config('rides.max_offers')) {
            $this->giveUp($ride);

            return;
        }

        $driver = $this->nearestDriver(new Point($ride->pickup_lat, $ride->pickup_lng), $declined);

        if (! $driver) {
            $this->giveUp($ride);

            return;
        }

        $ride->forceFill([
            'offered_driver_id' => $driver->id,
            'offer_expires_at' => now()->addSeconds((int) config('rides.offer_timeout_s')),
        ])->save();

        RideOffered::dispatch($ride, $driver);
    }

    /** @param  int[]  $excludeIds */
    public function nearestDriver(Point $pickup, array $excludeIds = []): ?Driver
    {
        $radius = (int) config('rides.search_radius_m');
        // Bounding box prefilter, then exact distance in PHP.
        $dLat = $radius / 111320;
        $dLng = $radius / (111320 * max(0.1, cos(deg2rad($pickup->lat))));

        return Driver::query()
            ->dispatchable()
            ->whereNotIn('id', $excludeIds)
            ->whereBetween('lat', [$pickup->lat - $dLat, $pickup->lat + $dLat])
            ->whereBetween('lng', [$pickup->lng - $dLng, $pickup->lng + $dLng])
            ->get()
            ->map(fn (Driver $d) => [$d, $pickup->distanceTo(new Point($d->lat, $d->lng))])
            ->filter(fn ($pair) => $pair[1] <= $radius)
            ->sortBy(fn ($pair) => $pair[1])
            ->map(fn ($pair) => $pair[0])
            ->first();
    }

    /** @return bool whether the driver got the ride */
    public function accept(Ride $ride, Driver $driver): bool
    {
        $accepted = DB::transaction(function () use ($ride, $driver) {
            $fresh = Ride::whereKey($ride->id)->lockForUpdate()->first();

            if ($fresh->status !== RideStatus::Searching
                || $fresh->offered_driver_id !== $driver->id
                || $fresh->offer_expires_at?->isPast()) {
                return false;
            }

            $fresh->forceFill([
                'driver_id' => $driver->id,
                'status' => RideStatus::Accepted,
                'accepted_at' => now(),
                'offered_driver_id' => null,
                'offer_expires_at' => null,
            ])->save();

            return true;
        });

        if ($accepted) {
            RideUpdated::dispatch($ride->refresh());
        }

        return $accepted;
    }

    public function decline(Ride $ride, Driver $driver): void
    {
        $moveOn = DB::transaction(function () use ($ride, $driver) {
            $fresh = Ride::whereKey($ride->id)->lockForUpdate()->first();

            if ($fresh->status !== RideStatus::Searching || $fresh->offered_driver_id !== $driver->id) {
                return false;
            }

            $fresh->forceFill([
                'declined_driver_ids' => array_values(array_unique([...($fresh->declined_driver_ids ?? []), $driver->id])),
                'offered_driver_id' => null,
                'offer_expires_at' => null,
            ])->save();

            return true;
        });

        if ($moveOn) {
            $this->dispatch($ride->refresh());
        }
    }

    /** Called every few seconds by the scheduler. Returns how many offers expired. */
    public function expireOffers(): int
    {
        $rides = Ride::where('status', RideStatus::Searching->value)
            ->whereNotNull('offered_driver_id')
            ->where('offer_expires_at', '<', now())
            ->get();

        foreach ($rides as $ride) {
            $this->decline($ride, $ride->offeredDriver);
        }

        return $rides->count();
    }

    private function giveUp(Ride $ride): void
    {
        $ride->forceFill([
            'status' => RideStatus::NoDriver,
            'offered_driver_id' => null,
            'offer_expires_at' => null,
        ])->save();

        RideUpdated::dispatch($ride);
    }
}
