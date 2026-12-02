<?php

namespace App\Events;

use App\Models\Driver;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Live driver position, sent to the passenger of the driver's active ride. */
class DriverLocationUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $rideId, public Driver $driver) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("rides.{$this->rideId}")];
    }

    public function broadcastAs(): string
    {
        return 'driver.location';
    }

    public function broadcastWith(): array
    {
        return [
            'lat' => $this->driver->lat,
            'lng' => $this->driver->lng,
            'heading' => $this->driver->heading,
        ];
    }
}
