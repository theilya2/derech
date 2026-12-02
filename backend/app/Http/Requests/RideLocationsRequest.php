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
            'payment_method' => ['sometimes', 'in:cash,card'],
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
