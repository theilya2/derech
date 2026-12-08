<?php

namespace App\Http\Resources;

use App\Enums\RideStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Ride */
class RideResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'pickup' => ['lat' => $this->pickup_lat, 'lng' => $this->pickup_lng, 'address' => $this->pickup_address],
            'dropoff' => ['lat' => $this->dropoff_lat, 'lng' => $this->dropoff_lng, 'address' => $this->dropoff_address],
            'estimated_distance_m' => $this->estimated_distance_m,
            'estimated_duration_s' => $this->estimated_duration_s,
            'estimated_fare' => $this->estimated_fare,
            'final_fare' => $this->final_fare,
            'agreed_fare' => $this->agreed_fare,
            'passenger_can_cancel' => \App\Services\Rides\RideService::passengerCanCancel($this->resource),
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'bidding_ends_at' => $this->bidding_ends_at?->toIso8601String(),
            'arrive_by' => $this->arrive_by?->toIso8601String(),
            'currency' => $this->currency,
            'payment_method' => $this->payment_method->value,
            'vehicle_type' => $this->vehicle_type,
            'payment_status' => $this->payment_status,
            // The driver's live position only while they are on the way or driving.
            'driver' => $this->whenLoaded('driver', fn () => $this->driver
                ? (new DriverResource($this->driver))->withLocation(in_array($this->status, [RideStatus::Accepted, RideStatus::Arrived, RideStatus::InProgress], true))
                : null),
            // Drivers who are only looking at an open ride don't get the passenger's number.
            'passenger' => $this->whenLoaded('passenger', fn () => [
                'name' => $this->passenger->name,
                'phone' => $this->driver_id ? $this->passenger->phone : null,
                'rating' => $this->passenger->rating_avg,
            ]),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'arrived_at' => $this->arrived_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancelled_by' => $this->cancelled_by,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
