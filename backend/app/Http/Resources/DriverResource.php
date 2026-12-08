<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a passenger sees about their driver. The driver's own profile
 * adds status and documents (see DriverProfileResource).
 *
 * @mixin \App\Models\Driver
 */
class DriverResource extends JsonResource
{
    private bool $withPhone = true;

    private bool $withLocation = true;

    public function withPhone(bool $on): static
    {
        $this->withPhone = $on;

        return $this;
    }

    public function withLocation(bool $on): static
    {
        $this->withLocation = $on;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->user?->name,
            'phone' => $this->withPhone ? $this->user?->phone : null,
            'rating' => $this->user?->rating_avg,
            'type' => $this->type->value,
            'vehicle' => [
                'make' => $this->vehicle_make,
                'model' => $this->vehicle_model,
                'color' => $this->vehicle_color,
                'year' => $this->vehicle_year,
                'plate' => $this->plate_number,
            ],
            'location' => $this->withLocation && $this->lat !== null ? ['lat' => $this->lat, 'lng' => $this->lng, 'heading' => $this->heading] : null,
        ];
    }
}
