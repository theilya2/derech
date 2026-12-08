<?php

namespace Tests\Feature;

use App\Enums\DriverStatus;
use App\Models\Driver;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private array $trip = [
        'pickup' => ['lat' => 32.0753, 'lng' => 34.7748, 'address' => 'דיזנגוף סנטר'],
        'dropoff' => ['lat' => 32.0745, 'lng' => 34.7920, 'address' => 'עזריאלי'],
    ];

    public function test_open_ride_hides_the_passenger_phone_until_a_driver_is_chosen(): void
    {
        $driver = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        $passenger = User::factory()->create(['phone' => '+972509998877']);
        Sanctum::actingAs($passenger);
        $rideId = $this->postJson('/api/v1/rides', $this->trip)->assertCreated()->json('data.id');

        Sanctum::actingAs($driver->user);
        $this->getJson('/api/v1/driver/open-rides')
            ->assertJsonPath('data.0.id', $rideId)
            ->assertJsonPath('data.0.passenger.phone', null);
        $bidId = $this->postJson("/api/v1/driver/rides/{$rideId}/bid", ['amount' => 4000])->json('data.id');

        // The passenger doesn't get bidding drivers' numbers either.
        Sanctum::actingAs($passenger);
        $this->getJson("/api/v1/rides/{$rideId}/bids")->assertJsonPath('data.0.driver.phone', null);

        // Once chosen, both sides can call each other.
        $this->postJson("/api/v1/rides/{$rideId}/bids/{$bidId}/accept")
            ->assertJsonPath('data.driver.phone', $driver->user->phone);
        Sanctum::actingAs($driver->user);
        $this->getJson('/api/v1/driver/rides/current')->assertJsonPath('data.passenger.phone', '+972509998877');
    }

    public function test_driver_location_is_hidden_after_the_ride(): void
    {
        $driver = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        $passenger = User::factory()->create();
        Sanctum::actingAs($passenger);
        $rideId = $this->postJson('/api/v1/rides', $this->trip)->json('data.id');
        Sanctum::actingAs($driver->user);
        $bidId = $this->postJson("/api/v1/driver/rides/{$rideId}/bid", ['amount' => 4000])->json('data.id');
        Sanctum::actingAs($passenger);
        $this->postJson("/api/v1/rides/{$rideId}/bids/{$bidId}/accept")->assertJsonPath('data.driver.location.lat', 32.0760);

        Sanctum::actingAs($driver->user);
        foreach (['arrived', 'in_progress', 'completed'] as $s) {
            $this->postJson("/api/v1/driver/rides/{$rideId}/status", ['status' => $s])->assertOk();
        }

        Sanctum::actingAs($passenger);
        $this->getJson("/api/v1/rides/{$rideId}")
            ->assertJsonPath('data.driver.location', null)
            ->assertJsonPath('data.driver.phone', $driver->user->phone);
    }

    public function test_other_users_rides_are_not_reachable(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        $rideId = $this->postJson('/api/v1/rides', $this->trip)->json('data.id');

        $stranger = User::factory()->create();
        Sanctum::actingAs($stranger);
        $this->getJson("/api/v1/rides/{$rideId}")->assertNotFound();
        $this->getJson("/api/v1/rides/{$rideId}/bids")->assertNotFound();
        $this->postJson("/api/v1/rides/{$rideId}/cancel")->assertNotFound();

        $otherDriver = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        Sanctum::actingAs($otherDriver->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/status", ['status' => 'arrived'])->assertNotFound();
        $this->postJson("/api/v1/driver/rides/{$rideId}/cancel")->assertNotFound();
    }

    public function test_suspended_driver_cannot_reapply_to_reset_status(): void
    {
        $driver = Driver::factory()->create(['status' => DriverStatus::Suspended]);
        Sanctum::actingAs($driver->user);

        $this->post('/api/v1/driver/apply', [
            'name' => 'נהג', 'type' => 'taxi', 'id_number' => '123456782', 'license_number' => '1234567',
            'license_issued_at' => '2015-01-01', 'taxi_license_number' => '7654321',
            'vehicle_make' => 'טויוטה', 'vehicle_model' => 'קורולה', 'vehicle_color' => 'לבן', 'vehicle_year' => 2022,
            'plate_number' => '12-345-67', 'insurance_expires_at' => now()->addYear()->toDateString(),
            'license_front' => UploadedFile::fake()->image('f.jpg'), 'license_back' => UploadedFile::fake()->image('b.jpg'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->assertSame(DriverStatus::Suspended, $driver->fresh()->status);
    }

    public function test_responses_carry_security_headers(): void
    {
        $this->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_admin_can_reset_a_forgotten_password(): void
    {
        $user = User::factory()->create(['phone' => '+972501112233', 'password' => 'old-password-1']);
        $user->createToken('mobile');
        $admin = User::factory()->create(['role' => \App\Enums\UserRole::Admin, 'password' => 'admin-pass-123', 'email' => 'a@example.test']);

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Filament\Resources\Users\Pages\ListUsers::class)
            ->callTableAction('resetPassword', $user);

        $user->refresh();
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check('old-password-1', $user->password));
        $this->assertSame(0, $user->tokens()->count());
    }
}
