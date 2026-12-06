<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RideLocationsRequest;
use App\Http\Resources\RideBidResource;
use App\Http\Resources\RideResource;
use App\Models\RideBid;
use App\Services\Bidding\Bidding;
use App\Models\Ride;
use App\Services\Rides\RideService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Passenger endpoints. */
class RideController extends Controller
{
    public function __construct(private RideService $rides, private Bidding $bidding) {}

    public function estimate(RideLocationsRequest $request): JsonResponse
    {
        return response()->json($this->rides->quote($request->pickup(), $request->dropoff()) + [
            // Earliest booking ahead, so the app's time picker matches the server's rule.
            'schedule_min_ahead_min' => \App\Services\Rides\DriverBreach::scheduleLockHours() * 60 + 30,
            // Lets the app offer "רכב פרטי" only when the admin switched it on.
            'private_drivers_enabled' => (bool) \App\Models\Setting::get('private_drivers_enabled', false),
        ]);
    }

    public function store(RideLocationsRequest $request): RideResource
    {
        $ride = $this->rides->request($request->user(), $request->validated());

        return new RideResource($ride->load('driver.user'));
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return RideResource::collection(
            $request->user()->rides()->with('driver.user')->latest('id')->paginate(20)
        );
    }

    public function current(Request $request): JsonResponse
    {
        $ride = $request->user()->rides()->activeNow()->with('driver.user')->latest('id')->first();

        return response()->json(['data' => $ride ? new RideResource($ride) : null]);
    }

    /** Booked future rides: still collecting offers, or with a driver. */
    public function upcoming(Request $request): AnonymousResourceCollection
    {
        return RideResource::collection(
            $request->user()->rides()
                ->whereNotNull('scheduled_at')
                ->whereIn('status', ['searching', 'scheduled'])
                ->with('driver.user')
                ->orderBy('scheduled_at')
                ->get()
        );
    }

    /** Drivers' price offers for this ride, cheapest first. */
    public function bids(Request $request, Ride $ride): JsonResponse
    {
        $this->authorizePassenger($request, $ride);

        return response()->json([
            'data' => RideBidResource::collection($this->bidding->offers($ride))->resolve(),
            'bidding_ends_at' => $ride->bidding_ends_at?->toIso8601String(),
        ]);
    }

    public function chooseBid(Request $request, Ride $ride, RideBid $bid): RideResource
    {
        $this->authorizePassenger($request, $ride);

        return new RideResource($this->bidding->choose($ride, $bid)->load('driver.user'));
    }

    public function show(Request $request, Ride $ride): RideResource
    {
        $this->authorizePassenger($request, $ride);

        return new RideResource($ride->load('driver.user'));
    }

    public function cancel(Request $request, Ride $ride): RideResource
    {
        $this->authorizePassenger($request, $ride);
        $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        return new RideResource($this->rides->cancel($ride, 'passenger', $request->input('reason')));
    }

    public function rate(Request $request, Ride $ride): JsonResponse
    {
        $this->authorizePassenger($request, $ride);
        $data = $request->validate([
            'stars' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $this->rides->rate($ride, $request->user(), $data['stars'], $data['comment'] ?? null);

        return response()->json(['message' => 'ok']);
    }

    private function authorizePassenger(Request $request, Ride $ride): void
    {
        abort_unless($ride->passenger_id === $request->user()->id, 404);
    }
}
