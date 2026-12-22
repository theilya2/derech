<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/** @mixin \App\Models\Driver */
class DriverProfileResource extends DriverResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'status' => $this->status->value,
            // For contacting us; null for licensed taxis. Never shown to passengers.
            'driver_number' => $this->driver_number,
            'is_online' => $this->is_online,
            // Reach for rides now: km, 0 = all rides. Platform default until the driver chooses.
            'ride_radius_km' => $this->ride_radius_km ?? round(\App\Services\Bidding\Bidding::radiusM() / 1000, 1),
            'ride_radius_is_default' => $this->ride_radius_km === null,
            'warnings_count' => (int) $this->warnings_count,
            'id_number' => $this->id_number,
            'license_number' => $this->license_number,
            'license_issued_at' => $this->license_issued_at?->toDateString(),
            'taxi_license_number' => $this->taxi_license_number,
            'insurance_expires_at' => $this->insurance_expires_at?->toDateString(),
            'has_license_photos' => $this->license_front_path !== null && $this->license_back_path !== null,
            'admin_note' => $this->admin_note,
            'billing' => \App\Http\Controllers\Api\DriverController::billingSummary($this->resource, app(\App\Services\Billing\DriverBilling::class)),
        ];
    }
}
