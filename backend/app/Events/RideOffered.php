<?php

namespace App\Events;

use App\Http\Resources\RideResource;
use App\Models\Driver;
use App\Models\Ride;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A new ride offer for one driver, who has a few seconds to accept. */
class RideOffered implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Ride $ride, public Driver $driver) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("drivers.{$this->driver->id}")];
    }

    public function broadcastAs(): string
    {
        return 'ride.offered';
    }

    public function broadcastWith(): array
    {
        return [
            'ride' => (new RideResource($this->ride))->resolve(),
            'expires_at' => $this->ride->offer_expires_at?->toIso8601String(),
        ];
    }
}
