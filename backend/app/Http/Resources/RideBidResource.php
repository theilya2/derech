<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One driver's offer, as the passenger sees it. Wraps ['bid' => RideBid, 'distance_m', 'eta_s']. */
class RideBidResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $bid = $this->resource['bid'];

        return [
            'id' => $bid->id,
            'amount' => $bid->amount,
            'distance_m' => $this->resource['distance_m'],
            'eta_s' => $this->resource['eta_s'],
            'driver' => new DriverResource($bid->driver),
            'updated_at' => $bid->updated_at?->toIso8601String(),
        ];
    }
}
