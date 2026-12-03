<?php

namespace App\Events;

use App\Http\Resources\RideResource;
use App\Models\Ride;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Any change to a ride (status, driver assigned, fare). Sent to passenger and driver. */
class RideUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Ride $ride) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("rides.{$this->ride->id}")];
    }

    public function broadcastAs(): string
    {
        return 'ride.updated';
    }

    public function broadcastWith(): array
    {
        return ['ride' => (new RideResource($this->ride->loadMissing('driver.user')))->resolve()];
    }
}
