<?php

namespace App\Services\Bidding;

use App\Enums\RideStatus;
use App\Events\RideBidRequested;
use App\Events\RideBidsChanged;
use App\Events\RideUpdated;
use App\Models\Driver;
use App\Models\Ride;
use App\Models\RideBid;
use App\Models\Setting;
use App\Services\Geo\Point;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Price offers: a new ride goes to every available driver within the
 * radius, each can offer a price until the window closes, and the
 * passenger picks one offer, which assigns that driver.
 */
class Bidding
{
    private const CITY_SPEED_MS = 30 * 1000 / 3600;

    public static function radiusM(): int
    {
        return (int) round((float) Setting::get('bid_radius_km', config('rides.bid_radius_km')) * 1000);
    }

    public static function windowS(): int
    {
        return (int) Setting::get('bid_window_s', config('rides.bid_window_s'));
    }

    public function open(Ride $ride): void
    {
        // A booked ride collects offers until the lock time before it (admin setting, 6 h).
        $ends = $ride->scheduled_at
            ? $ride->scheduled_at->copy()->subHours(\App\Services\Rides\DriverBreach::scheduleLockHours())
            : now()->addSeconds(self::windowS());
        $ride->forceFill(['bidding_ends_at' => $ends])->save();

        $drivers = $ride->scheduled_at
            ? Driver::query()->dispatchable()->get() // booked rides go to every available driver
            : $this->driversNear(new Point($ride->pickup_lat, $ride->pickup_lng));
        foreach ($drivers->filter(fn (Driver $d) => self::fits($ride, $d)) as $driver) {
            RideBidRequested::dispatch($ride, $driver);
        }
    }

    /** Whether the driver's vehicle is what the passenger asked for (null = any). */
    public static function fits(Ride $ride, Driver $driver): bool
    {
        return $ride->vehicle_type === null || $ride->vehicle_type === $driver->type->value;
    }

    /** A driver's reach in meters: their own choice, else the platform default. 0 = all rides. */
    public static function radiusFor(Driver $driver): int
    {
        return $driver->ride_radius_km !== null ? (int) round($driver->ride_radius_km * 1000) : self::radiusM();
    }

    /** @return Collection<int, Driver> available drivers whose reach covers the pickup */
    public function driversNear(Point $pickup): Collection
    {
        return Driver::query()
            ->dispatchable()
            ->get()
            ->filter(function (Driver $d) use ($pickup) {
                $r = self::radiusFor($d);

                return $r <= 0 || $pickup->distanceTo(new Point($d->lat, $d->lng)) <= $r;
            })
            ->values();
    }

    /**
     * Rides this driver can offer a price on now: rides now within the radius
     * (when the driver is online and free), and booked rides anywhere.
     *
     * @return Collection<int, Ride>
     */
    public function openRidesFor(Driver $driver): Collection
    {
        if (! $driver->isApproved() || ! $driver->is_online) {
            return collect();
        }
        $types = ['taxi'];
        if (Setting::get('private_drivers_enabled', false)) {
            $types[] = 'private';
        }
        if (! in_array($driver->type->value, $types, true)) {
            return collect();
        }
        $freeNow = Driver::query()->dispatchable()->whereKey($driver->id)->exists();
        $me = $driver->lat !== null ? new Point($driver->lat, $driver->lng) : null;
        $radius = self::radiusFor($driver);

        return Ride::query()
            ->where('status', RideStatus::Searching->value)
            ->where('bidding_ends_at', '>', now())
            ->with(['passenger', 'bids' => fn ($q) => $q->where('driver_id', $driver->id)])
            ->orderByRaw('scheduled_at is not null')
            ->oldest('id')
            ->limit(50)
            ->get()
            ->filter(fn (Ride $r) => self::fits($r, $driver))
            ->filter(fn (Ride $r) => $r->scheduled_at !== null
                || ($freeNow && $me && ($radius <= 0 || $me->distanceTo(new Point($r->pickup_lat, $r->pickup_lng)) <= $radius)))
            ->values();
    }

    public function bid(Ride $ride, Driver $driver, int $amount): RideBid
    {
        $open = $this->openRidesFor($driver)->contains(fn (Ride $r) => $r->id === $ride->id);
        if (! $open) {
            throw ValidationException::withMessages(['ride' => __('rides.bid_closed')]);
        }

        $bid = RideBid::updateOrCreate(
            ['ride_id' => $ride->id, 'driver_id' => $driver->id],
            ['amount' => $amount, 'status' => 'pending'],
        );

        RideBidsChanged::dispatch($ride);

        return $bid;
    }

    /**
     * Offers the passenger can pick from, cheapest first, with the driver's
     * distance and a rough arrival time.
     *
     * @return Collection<int, array{bid: RideBid, distance_m: int, eta_s: int}>
     */
    public function offers(Ride $ride): Collection
    {
        $pickup = new Point($ride->pickup_lat, $ride->pickup_lng);

        return $ride->bids()
            ->where('status', 'pending')
            ->with('driver.user')
            ->orderBy('amount')
            ->get()
            ->map(function (RideBid $bid) use ($pickup) {
                $d = $bid->driver;
                $dist = $d->lat !== null ? (int) round($pickup->distanceTo(new Point($d->lat, $d->lng))) : 0;

                return ['bid' => $bid, 'distance_m' => $dist, 'eta_s' => (int) round($dist * 1.3 / self::CITY_SPEED_MS)];
            });
    }

    public function choose(Ride $ride, RideBid $bid): Ride
    {
        $ok = DB::transaction(function () use ($ride, $bid) {
            $fresh = Ride::whereKey($ride->id)->lockForUpdate()->first();
            $bid = RideBid::whereKey($bid->id)->lockForUpdate()->first();

            if ($fresh->status !== RideStatus::Searching || ! $bid || $bid->ride_id !== $fresh->id || $bid->status !== 'pending') {
                return false;
            }
            // The driver may have gone offline or taken another ride meanwhile.
            $driver = Driver::whereKey($bid->driver_id)->lockForUpdate()->first();
            $scheduled = $fresh->scheduled_at !== null;
            if (! $driver || ! $driver->isApproved() || (! $scheduled && (! $driver->is_online || $driver->activeRide()))) {
                $bid->forceFill(['status' => 'rejected'])->save();

                return false;
            }

            $pickup = new Point($fresh->pickup_lat, $fresh->pickup_lng);
            $etaS = $driver->lat !== null ? (int) round($pickup->distanceTo(new Point($driver->lat, $driver->lng)) * 1.3 / self::CITY_SPEED_MS) : 600;

            $fresh->forceFill([
                'driver_id' => $driver->id,
                'status' => $scheduled ? RideStatus::Scheduled : RideStatus::Accepted,
                'accepted_at' => now(),
                'agreed_fare' => $bid->amount,
                'bidding_ends_at' => null,
                // What the driver committed to: the booked time, or now plus the drive over.
                'arrive_by' => $scheduled ? $fresh->scheduled_at : now()->addSeconds(max(300, $etaS)),
            ])->save();
            $bid->forceFill(['status' => 'accepted'])->save();
            $fresh->bids()->whereKeyNot($bid->id)->where('status', 'pending')->update(['status' => 'rejected']);

            return true;
        });

        if (! $ok) {
            throw ValidationException::withMessages(['bid' => __('rides.bid_gone')]);
        }

        $ride->refresh();
        RideUpdated::dispatch($ride);

        return $ride;
    }

    /** Close rides nobody bid on, and rides whose offers the passenger left unanswered. */
    public function expire(): int
    {
        $grace = (int) config('rides.bid_choose_grace_s');
        $rides = Ride::where('status', RideStatus::Searching->value)
            ->whereNotNull('bidding_ends_at')
            ->where('bidding_ends_at', '<', now())
            ->withCount(['bids' => fn ($q) => $q->where('status', 'pending')])
            ->get()
            ->filter(fn (Ride $r) => $r->bids_count === 0
                || $r->scheduled_at !== null // booked rides: offers must be picked before the window ends
                || $r->bidding_ends_at->lt(now()->subSeconds($grace)));

        foreach ($rides as $ride) {
            $ride->forceFill(['status' => RideStatus::NoDriver, 'bidding_ends_at' => null])->save();
            $ride->bids()->where('status', 'pending')->update(['status' => 'rejected']);
            RideUpdated::dispatch($ride);
        }

        return $rides->count();
    }
}
