<?php

namespace App\Services\Rides;

use App\Enums\PaymentMethod;
use App\Enums\RideStatus;
use App\Events\RideUpdated;
use App\Models\Ride;
use App\Models\RideRating;
use App\Models\User;
use App\Services\Billing\DriverBilling;
use App\Services\Bidding\Bidding;
use App\Services\Dispatch\Dispatcher;
use App\Services\Geo\Point;
use App\Services\Geo\RouteEstimator;
use App\Services\Pricing\FareCalculator;
use Illuminate\Validation\ValidationException;

class RideService
{
    public function __construct(
        private RouteEstimator $routes,
        private FareCalculator $fares,
        private Dispatcher $dispatcher,
        private Bidding $bidding,
        private DriverBilling $billing,
    ) {}

    /** @return array{distance_m:int, duration_s:int, fare:int, currency:string} */
    public function quote(Point $pickup, Point $dropoff): array
    {
        $route = $this->routes->estimate($pickup, $dropoff);

        return [
            'distance_m' => $route->distanceM,
            'duration_s' => $route->durationS,
            'fare' => $this->fares->estimate($route),
            'currency' => config('rides.currency'),
        ];
    }

    public function request(User $passenger, array $data): Ride
    {
        $scheduledAt = ! empty($data['scheduled_at']) ? \Illuminate\Support\Carbon::parse($data['scheduled_at']) : null;
        if (! $scheduledAt && $passenger->rides()->activeNow()->exists()) {
            throw ValidationException::withMessages(['ride' => __('rides.already_active')]);
        }

        $quote = $this->quote(
            new Point((float) $data['pickup']['lat'], (float) $data['pickup']['lng']),
            new Point((float) $data['dropoff']['lat'], (float) $data['dropoff']['lng']),
        );

        $ride = Ride::create([
            'passenger_id' => $passenger->id,
            'pickup_lat' => $data['pickup']['lat'],
            'pickup_lng' => $data['pickup']['lng'],
            'pickup_address' => $data['pickup']['address'] ?? null,
            'dropoff_lat' => $data['dropoff']['lat'],
            'dropoff_lng' => $data['dropoff']['lng'],
            'dropoff_address' => $data['dropoff']['address'] ?? null,
            'estimated_distance_m' => $quote['distance_m'],
            'estimated_duration_s' => $quote['duration_s'],
            'estimated_fare' => $quote['fare'],
            'payment_method' => $data['payment_method'] ?? 'cash',
            'scheduled_at' => $scheduledAt,
            'vehicle_type' => $data['vehicle_type'] ?? 'taxi',
        ]);

        if (config('rides.matching') === 'bids' || $scheduledAt) {
            $this->bidding->open($ride->refresh());
        } else {
            $this->dispatcher->dispatch($ride->refresh());
        }

        return $ride->refresh();
    }

    /** Driver moves the ride to its next step: arrived, then in progress, then completed. */
    public function advance(Ride $ride, RideStatus $to): Ride
    {
        if ($ride->status->nextForDriver() !== $to) {
            throw ValidationException::withMessages(['status' => __('rides.bad_transition')]);
        }

        $ride->status = $to;
        match ($to) {
            RideStatus::Arrived => $ride->arrived_at = now(),
            RideStatus::InProgress => $ride->started_at = now(),
            RideStatus::Completed => $this->complete($ride),
            default => null,
        };
        $ride->save();

        if ($to === RideStatus::Completed) {
            $this->billing->chargeCommission($ride);
        }

        RideUpdated::dispatch($ride);

        return $ride;
    }

    /**
     * Passenger cancellation (owner's rule): free while waiting for offers;
     * once a driver is chosen, an immediate ride can't be cancelled and a
     * booked ride only until schedule_lock_hours before its time.
     */
    public static function passengerCanCancel(Ride $ride): bool
    {
        return match ($ride->status) {
            RideStatus::Searching => true,
            RideStatus::Scheduled => $ride->scheduled_at !== null
                && now()->lt($ride->scheduled_at->copy()->subHours(DriverBreach::scheduleLockHours())),
            default => false,
        };
    }

    public function cancel(Ride $ride, string $by, ?string $reason = null): Ride
    {
        if ($by === 'passenger' && ! self::passengerCanCancel($ride)) {
            throw ValidationException::withMessages(['ride' => __(
                $ride->status === RideStatus::Scheduled ? 'rides.passenger_cancel_too_late' : 'rides.passenger_cannot_cancel',
                ['hours' => DriverBreach::scheduleLockHours()],
            )]);
        }

        if (! in_array($ride->status, [RideStatus::Searching, RideStatus::Scheduled, RideStatus::Accepted, RideStatus::Arrived], true)) {
            throw ValidationException::withMessages(['ride' => __('rides.cannot_cancel')]);
        }

        $ride->bids()->where('status', 'pending')->update(['status' => 'rejected']);
        $ride->forceFill([
            'status' => RideStatus::Cancelled,
            'bidding_ends_at' => null,
            'cancelled_at' => now(),
            'cancelled_by' => $by,
            'cancel_reason' => $reason,
            'offered_driver_id' => null,
            'offer_expires_at' => null,
        ])->save();

        RideUpdated::dispatch($ride);

        return $ride;
    }

    public function rate(Ride $ride, User $rater, int $stars, ?string $comment): RideRating
    {
        if ($ride->status !== RideStatus::Completed) {
            throw ValidationException::withMessages(['ride' => __('rides.rate_after_complete')]);
        }

        if ($ride->ratings()->where('rater_id', $rater->id)->exists()) {
            throw ValidationException::withMessages(['ride' => __('rides.already_rated')]);
        }

        $ratee = $rater->id === $ride->passenger_id ? $ride->driver->user : $ride->passenger;

        $rating = $ride->ratings()->create([
            'rater_id' => $rater->id,
            'ratee_id' => $ratee->id,
            'stars' => $stars,
            'comment' => $comment,
        ]);

        $ratee->recalculateRating();

        return $rating;
    }

    private function complete(Ride $ride): void
    {
        $ride->completed_at = now();

        // Fare uses the actual trip time. Distance stays the planned route
        // until the driver app sends a recorded track.
        $durationS = $ride->started_at
            ? max(0, (int) $ride->started_at->diffInSeconds(now()))
            : $ride->estimated_duration_s;

        // An agreed price (from the driver's offer) is what the passenger pays.
        $ride->final_fare = $ride->agreed_fare ?? $this->fares->calculate($ride->estimated_distance_m, $durationS);

        // Cash or Bit go straight to the driver at the end of the ride.
        if (in_array($ride->payment_method, [PaymentMethod::Cash, PaymentMethod::Bit], true)) {
            $ride->payment_status = 'paid';
        }
    }
}
