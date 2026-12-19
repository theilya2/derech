<?php

namespace App\Http\Controllers\Api;

use App\Enums\DriverStatus;
use App\Enums\DriverType;
use App\Enums\RideStatus;
use App\Enums\UserRole;
use App\Events\DriverLocationUpdated;
use App\Http\Controllers\Controller;
use App\Http\Resources\DriverProfileResource;
use App\Http\Resources\RideResource;
use App\Models\Driver;
use App\Models\Ride;
use App\Services\Billing\DriverBilling;
use App\Services\Bidding\Bidding;
use App\Services\Dispatch\Dispatcher;
use App\Services\Rides\DriverBreach;
use App\Services\Rides\RideService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Driver app endpoints. */
class DriverController extends Controller
{
    public function __construct(
        private Dispatcher $dispatcher,
        private RideService $rides,
        private Bidding $bidding,
        private DriverBreach $breach,
        private DriverBilling $billing,
    ) {}

    /** Sign up as a driver (or update a pending/rejected application). */
    public function apply(Request $request): DriverProfileResource
    {
        $user = $request->user();
        $existing = $user->driver;

        if ($existing && $existing->isApproved()) {
            throw ValidationException::withMessages(['driver' => __('rides.already_driver')]);
        }
        // A suspended driver can't reset their own status by applying again.
        if ($existing && $existing->status === DriverStatus::Suspended) {
            throw ValidationException::withMessages(['driver' => __('rides.driver_suspended')]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(DriverType::class)],
            'id_number' => ['required', 'digits_between:5,9'],
            'license_number' => ['required', 'string', 'max:30'],
            'license_issued_at' => ['required', 'date', 'before:today'],
            'taxi_license_number' => ['required_if:type,taxi', 'nullable', 'string', 'max:30'],
            'vehicle_make' => ['required', 'string', 'max:50'],
            'vehicle_model' => ['required', 'string', 'max:50'],
            'vehicle_color' => ['required', 'string', 'max:30'],
            'vehicle_year' => ['required', 'integer', 'min:1990', 'max:'.(now()->year + 1)],
            'plate_number' => ['required', 'string', 'max:15'],
            'insurance_expires_at' => ['required', 'date', 'after:today'],
            // Both sides of the driving licence; required unless already on file.
            'license_front' => [$existing?->license_front_path ? 'nullable' : 'required', 'image', 'max:10240'],
            'license_back' => [$existing?->license_back_path ? 'nullable' : 'required', 'image', 'max:10240'],
        ]);

        $photos = [];
        foreach (['front', 'back'] as $side) {
            if ($file = $request->file("license_{$side}")) {
                $photos["license_{$side}_path"] = $file->store("driver-licenses/{$user->id}", 'local');
                if ($old = $existing?->{"license_{$side}_path"}) {
                    \Illuminate\Support\Facades\Storage::disk('local')->delete($old);
                }
            }
            unset($data["license_{$side}"]);
        }

        $user->update(['name' => $data['name']]);
        unset($data['name']);

        $driver = Driver::updateOrCreate(
            ['user_id' => $user->id],
            $data + $photos + ['status' => DriverStatus::Pending],
        );
        $user->setRelation('driver', $driver);
        if ($user->role === UserRole::Passenger) {
            $user->forceFill(['role' => UserRole::Driver])->save();
        }

        return new DriverProfileResource($driver->load('user'));
    }

    public function me(Request $request): DriverProfileResource
    {
        return new DriverProfileResource($this->driver($request)->load('user'));
    }

    /** Which rides the driver wants: all (0) or within a radius in km. */
    public function preferences(Request $request): DriverProfileResource
    {
        $driver = $this->driver($request);
        $data = $request->validate(['ride_radius_km' => ['required', 'numeric', 'min:0', 'max:500']]);
        $driver->forceFill(['ride_radius_km' => $data['ride_radius_km']])->save();

        return new DriverProfileResource($driver->load('user'));
    }

    public function setOnline(Request $request): DriverProfileResource
    {
        $driver = $this->driver($request);
        $data = $request->validate(['online' => ['required', 'boolean']]);

        if ($data['online'] && ! $driver->isApproved()) {
            throw ValidationException::withMessages(['driver' => __('rides.driver_not_approved')]);
        }
        if ($data['online'] && $this->billing->isBlocked($driver)) {
            throw ValidationException::withMessages(['driver' => __('rides.driver_owes')]);
        }

        $driver->forceFill(['is_online' => $data['online']])->save();

        return new DriverProfileResource($driver->load('user'));
    }

    /** Called by the driver app every few seconds while online. */
    public function updateLocation(Request $request): JsonResponse
    {
        $driver = $this->driver($request);
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'heading' => ['nullable', 'integer', 'between:0,359'],
        ]);

        $driver->forceFill($data + ['location_updated_at' => now()])->save();

        if ($ride = $driver->activeRide()) {
            DriverLocationUpdated::dispatch($ride->id, $driver);
        }

        // The app stops reporting in the background once the driver is offline
        // (e.g. suspended from the admin panel).
        return response()->json(['message' => 'ok', 'online' => (bool) $driver->is_online || (bool) $ride]);
    }

    /** The offer waiting for this driver, if any (fallback when a socket event was missed). */
    public function offer(Request $request): JsonResponse
    {
        $driver = $this->driver($request);
        $ride = Ride::where('offered_driver_id', $driver->id)
            ->where('status', RideStatus::Searching->value)
            ->where('offer_expires_at', '>', now())
            ->first();

        return response()->json([
            'data' => $ride ? new RideResource($ride) : null,
            'expires_at' => $ride?->offer_expires_at?->toIso8601String(),
        ]);
    }

    /**
     * Nearby rides waiting for price offers, with this driver's own offer if any.
     * Also says when one of the driver's offers was picked (assigned_ride_id).
     */
    public function openRides(Request $request): JsonResponse
    {
        $driver = $this->driver($request);
        $assigned = $driver->activeRide();

        $rides = $this->bidding->openRidesFor($driver)->map(fn (Ride $r) => (new RideResource($r))->resolve() + [
            'my_bid' => $r->bids->first()?->amount,
            'distance_m' => (int) round((new \App\Services\Geo\Point($driver->lat, $driver->lng))->distanceTo(new \App\Services\Geo\Point($r->pickup_lat, $r->pickup_lng))),
        ]);

        return response()->json([
            'data' => $rides->values(),
            'assigned_ride_id' => $assigned?->id,
        ]);
    }

    public function bid(Request $request, Ride $ride): JsonResponse
    {
        $data = $request->validate(['amount' => ['required', 'integer', 'min:500', 'max:500000']]);
        $driver = $this->driver($request);
        if ($this->billing->isBlocked($driver)) {
            throw ValidationException::withMessages(['ride' => __('rides.driver_owes')]);
        }
        $bid = $this->bidding->bid($ride, $driver, $data['amount']);

        return response()->json(['data' => ['id' => $bid->id, 'amount' => $bid->amount]]);
    }

    /** Booked future rides this driver was chosen for. */
    public function scheduled(Request $request): AnonymousResourceCollection
    {
        return RideResource::collection(
            $this->driver($request)->rides()->where('status', RideStatus::Scheduled->value)->with('passenger')->orderBy('scheduled_at')->get()
        );
    }

    public function accept(Request $request, Ride $ride): RideResource
    {
        $driver = $this->driver($request);

        if (! $this->dispatcher->accept($ride, $driver)) {
            throw ValidationException::withMessages(['ride' => __('rides.offer_gone')]);
        }

        return new RideResource($ride->refresh()->load('passenger'));
    }

    public function decline(Request $request, Ride $ride): JsonResponse
    {
        $this->dispatcher->decline($ride, $this->driver($request));

        return response()->json(['message' => 'ok']);
    }

    public function current(Request $request): JsonResponse
    {
        $ride = $this->driver($request)->activeRide()?->load('passenger');

        return response()->json(['data' => $ride ? new RideResource($ride) : null]);
    }

    public function advance(Request $request, Ride $ride): RideResource
    {
        $this->authorizeDriver($request, $ride);
        $data = $request->validate([
            'status' => ['required', Rule::in([RideStatus::Arrived->value, RideStatus::InProgress->value, RideStatus::Completed->value])],
        ]);

        return new RideResource($this->rides->advance($ride, RideStatus::from($data['status']))->load('passenger'));
    }

    public function cancel(Request $request, Ride $ride): RideResource
    {
        $this->authorizeDriver($request, $ride);
        $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        // Cancelling late, after the passenger picked this driver, earns a warning.
        $breach = $this->breach->cancelIsBreach($ride);
        $ride = $this->rides->cancel($ride, 'driver', $request->input('reason'));
        if ($breach) {
            $this->breach->warn($ride->load('driver.user'), $ride->scheduled_at
                ? 'ביטל הזמנה מראש פחות מ־'.DriverBreach::scheduleLockHours().' שעות לפני הזמן'
                : 'ביטל נסיעה יותר מ־'.DriverBreach::cancelAfterMin().' דקות אחרי שהנוסע בחר בו');
        }

        return new RideResource($ride);
    }

    public function rate(Request $request, Ride $ride): JsonResponse
    {
        $this->authorizeDriver($request, $ride);
        $data = $request->validate([
            'stars' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $this->rides->rate($ride, $request->user(), $data['stars'], $data['comment'] ?? null);

        return response()->json(['message' => 'ok']);
    }

    public function history(Request $request): AnonymousResourceCollection
    {
        return RideResource::collection(
            $this->driver($request)->rides()->with('passenger')->latest('id')->paginate(20)
        );
    }

    /** Totals for today and the last 7 days, in agorot. */
    public function earnings(Request $request): JsonResponse
    {
        $completed = $this->driver($request)->rides()->where('status', RideStatus::Completed->value);

        return response()->json([
            'today' => (int) (clone $completed)->where('completed_at', '>=', now()->startOfDay())->sum('final_fare'),
            'today_rides' => (clone $completed)->where('completed_at', '>=', now()->startOfDay())->count(),
            'week' => (int) (clone $completed)->where('completed_at', '>=', now()->subDays(7))->sum('final_fare'),
            'week_rides' => (clone $completed)->where('completed_at', '>=', now()->subDays(7))->count(),
            'currency' => config('rides.currency'),
        ]);
    }

    /** The driver's account with the platform: what they owe and the latest lines. */
    public function billing(Request $request): JsonResponse
    {
        $driver = $this->driver($request);

        return response()->json([
            'data' => self::billingSummary($driver, $this->billing) + [
                'entries' => $driver->charges()->latest('id')->limit(100)->get()->map(fn ($c) => [
                    'id' => $c->id,
                    'type' => $c->type,
                    'label' => \App\Models\DriverCharge::TYPES[$c->type] ?? $c->type,
                    'amount' => $c->amount,
                    'note' => $c->note,
                    'ride_id' => $c->ride_id,
                    'created_at' => $c->created_at?->toIso8601String(),
                ]),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    public static function billingSummary(Driver $driver, DriverBilling $billing): array
    {
        return [
            'enabled' => DriverBilling::enabled(),
            'balance' => $driver->balance(),
            'subscription' => DriverBilling::subscription(),
            'commission_percent' => DriverBilling::commissionPercent(),
            'debt_limit' => DriverBilling::debtLimit(),
            'blocked' => $billing->isBlocked($driver),
            'pay_instructions' => DriverBilling::payInstructions(),
        ];
    }

    private function driver(Request $request): Driver
    {
        $driver = $request->user()->driver;
        abort_unless($driver, 403, __('rides.not_a_driver'));
        // Only the apply endpoint should answer 201 Created.
        $driver->wasRecentlyCreated = false;

        return $driver;
    }

    private function authorizeDriver(Request $request, Ride $ride): void
    {
        abort_unless($ride->driver_id === $this->driver($request)->id, 404);
    }
}
