<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RideLocationsRequest;
use App\Http\Resources\RideResource;
use App\Models\Ride;
use App\Services\Rides\RideService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Passenger endpoints. */
class RideController extends Controller
{
    public function __construct(private RideService $rides) {}

    public function estimate(RideLocationsRequest $request): JsonResponse
    {
        return response()->json($this->rides->quote($request->pickup(), $request->dropoff()));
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
        $ride = $request->user()->rides()->whereIn('status', Ride::ACTIVE_STATUSES)->with('driver.user')->latest('id')->first();

        return response()->json(['data' => $ride ? new RideResource($ride) : null]);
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
