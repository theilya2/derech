<?php

namespace App\Http\Requests;

use App\Services\Geo\Point;
use Illuminate\Foundation\Http\FormRequest;

class RideLocationsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'pickup.lat' => ['required', 'numeric', 'between:-90,90'],
            'pickup.lng' => ['required', 'numeric', 'between:-180,180'],
            'pickup.address' => ['nullable', 'string', 'max:255'],
            'dropoff.lat' => ['required', 'numeric', 'between:-90,90'],
            'dropoff.lng' => ['required', 'numeric', 'between:-180,180'],
            'dropoff.address' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['sometimes', 'in:cash,bit'],
            // Taxi, or a private car once the admin allows private drivers.
            'vehicle_type' => ['sometimes', 'nullable', \App\Models\Setting::get('private_drivers_enabled', false) ? 'in:taxi,private' : 'in:taxi'],
            // Booking ahead: drivers offer until the lock time before the ride
            // (admin setting, 6 h), so it must be later than that plus a bit.
            'scheduled_at' => ['nullable', 'date', 'after:+'.(\App\Services\Rides\DriverBreach::scheduleLockHours() * 60 + 30).' minutes', 'before:+30 days'],
        ];
    }

    public function messages(): array
    {
        return [
            'scheduled_at.after' => __('rides.schedule_too_soon', ['hours' => \App\Services\Rides\DriverBreach::scheduleLockHours()]),
        ];
    }

    public function pickup(): Point
    {
        return new Point((float) $this->input('pickup.lat'), (float) $this->input('pickup.lng'));
    }

    public function dropoff(): Point
    {
        return new Point((float) $this->input('dropoff.lat'), (float) $this->input('dropoff.lng'));
    }
}
