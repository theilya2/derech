<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\Driver> */
class DriverFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['role' => 'driver']),
            'type' => 'taxi',
            'status' => 'approved',
            'id_number' => fake()->numerify('#########'),
            'license_number' => fake()->numerify('#######'),
            'license_issued_at' => now()->subYears(6),
            'taxi_license_number' => fake()->numerify('######'),
            'vehicle_make' => 'Skoda',
            'vehicle_model' => 'Octavia',
            'vehicle_color' => 'צהוב',
            'vehicle_year' => 2022,
            'plate_number' => fake()->numerify('###-##-###'),
            'insurance_expires_at' => now()->addYear(),
        ];
    }

    /** Online at the given position, with a fresh location. */
    public function onlineAt(float $lat, float $lng): static
    {
        return $this->afterCreating(function ($driver) use ($lat, $lng) {
            $driver->forceFill([
                'is_online' => true,
                'lat' => $lat,
                'lng' => $lng,
                'location_updated_at' => now(),
            ])->save();
        });
    }

    public function private(): static
    {
        return $this->state(['type' => 'private', 'taxi_license_number' => null]);
    }

    public function pending(): static
    {
        return $this->state(['status' => 'pending']);
    }
}
