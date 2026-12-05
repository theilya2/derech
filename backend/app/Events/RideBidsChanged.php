<?php

namespace App\Events;

use App\Models\Ride;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Tells the passenger a driver offered (or changed) a price; the app then fetches the offers. */
class RideBidsChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Ride $ride) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("rides.{$this->ride->id}")];
    }

    public function broadcastAs(): string
    {
        return 'ride.bids';
    }

    public function broadcastWith(): array
    {
        return ['ride_id' => $this->ride->id];
    }
}
