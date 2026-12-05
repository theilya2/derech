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

/** A nearby passenger wants a ride: the driver can offer a price. */
class RideBidRequested implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Ride $ride, public Driver $driver) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("drivers.{$this->driver->id}")];
    }

    public function broadcastAs(): string
    {
        return 'ride.bid_request';
    }

    public function broadcastWith(): array
    {
        return ['ride' => (new RideResource($this->ride))->resolve()];
    }
}
