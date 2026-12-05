<?php

namespace Tests\Feature;

use App\Events\RideOffered;
use App\Events\RideUpdated;
use App\Models\Driver;
use App\Models\Ride;
use App\Models\Setting;
use App\Models\User;
use App\Services\Dispatch\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RideFlowTest extends TestCase
{
    use RefreshDatabase;

    // Dizengoff Center → Azrieli, Tel Aviv
    private array $trip = [
        'pickup' => ['lat' => 32.0753, 'lng' => 34.7748, 'address' => 'דיזנגוף סנטר'],
        'dropoff' => ['lat' => 32.0745, 'lng' => 34.7920, 'address' => 'עזריאלי'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // These tests cover the one-driver-at-a-time dispatcher; bidding has its own tests.
        config(['rides.matching' => 'nearest']);
    }

    public function test_full_ride_from_request_to_rating(): void
    {
        $near = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        Driver::factory()->onlineAt(32.0900, 34.7900)->create(); // farther away
        $passenger = User::factory()->create();

        // Passenger requests; nearest driver gets the offer.
        Sanctum::actingAs($passenger);
        $rideId = $this->postJson('/api/v1/rides', $this->trip)
            ->assertCreated()
            ->assertJsonPath('data.status', 'searching')
            ->json('data.id');

        $ride = Ride::find($rideId);
        $this->assertSame($near->id, $ride->offered_driver_id);
        $this->assertGreaterThanOrEqual(3000, $ride->estimated_fare);

        // Driver sees and accepts the offer.
        Sanctum::actingAs($near->user);
        $this->getJson('/api/v1/driver/offer')->assertJsonPath('data.id', $rideId);
        $this->postJson("/api/v1/driver/rides/{$rideId}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        // Passenger sees the driver and car.
        Sanctum::actingAs($passenger);
        $this->getJson('/api/v1/rides/current')
            ->assertJsonPath('data.driver.id', $near->id)
            ->assertJsonPath('data.driver.vehicle.model', 'Octavia');

        // Driver moves through the ride.
        Sanctum::actingAs($near->user);
        foreach (['arrived', 'in_progress', 'completed'] as $status) {
            $this->postJson("/api/v1/driver/rides/{$rideId}/status", ['status' => $status])
                ->assertOk()
                ->assertJsonPath('data.status', $status);
        }
        $this->assertNotNull(Ride::find($rideId)->final_fare);

        // Both sides rate each other.
        Sanctum::actingAs($passenger);
        $this->postJson("/api/v1/rides/{$rideId}/rate", ['stars' => 5])->assertOk();
        $this->postJson("/api/v1/rides/{$rideId}/rate", ['stars' => 4])->assertUnprocessable();

        Sanctum::actingAs($near->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/rate", ['stars' => 4])->assertOk();

        $this->assertSame(5.0, $near->user->fresh()->rating_avg);
        $this->assertSame(4.0, $passenger->fresh()->rating_avg);

        $this->getJson('/api/v1/driver/earnings')->assertJsonPath('today_rides', 1);
    }

    public function test_driver_cannot_skip_steps(): void
    {
        $driver = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        Sanctum::actingAs(User::factory()->create());
        $rideId = $this->postJson('/api/v1/rides', $this->trip)->json('data.id');

        Sanctum::actingAs($driver->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/accept")->assertOk();
        $this->postJson("/api/v1/driver/rides/{$rideId}/status", ['status' => 'completed'])->assertUnprocessable();
    }

    public function test_decline_moves_offer_to_next_driver_then_no_driver(): void
    {
        Event::fake([RideOffered::class, RideUpdated::class]);
        $first = Driver::factory()->onlineAt(32.0755, 34.7749)->create();
        $second = Driver::factory()->onlineAt(32.0800, 34.7800)->create();

        Sanctum::actingAs(User::factory()->create());
        $rideId = $this->postJson('/api/v1/rides', $this->trip)->json('data.id');
        $this->assertSame($first->id, Ride::find($rideId)->offered_driver_id);

        Sanctum::actingAs($first->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/decline")->assertOk();
        $this->assertSame($second->id, Ride::find($rideId)->offered_driver_id);

        // The first driver can no longer accept.
        $this->postJson("/api/v1/driver/rides/{$rideId}/accept")->assertUnprocessable();

        Sanctum::actingAs($second->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/decline")->assertOk();
        $this->assertSame('no_driver', Ride::find($rideId)->status->value);

        Event::assertDispatched(RideOffered::class, 2);
    }

    public function test_unanswered_offer_expires_to_next_driver(): void
    {
        $first = Driver::factory()->onlineAt(32.0755, 34.7749)->create();
        $second = Driver::factory()->onlineAt(32.0800, 34.7800)->create();
        Sanctum::actingAs(User::factory()->create());
        $rideId = $this->postJson('/api/v1/rides', $this->trip)->json('data.id');

        $this->travel(config('rides.offer_timeout_s') + 5)->seconds();
        // Keep both drivers' locations fresh.
        Driver::query()->update(['location_updated_at' => now()]);

        $this->artisan('rides:expire-offers')->assertSuccessful();
        $this->assertSame($second->id, Ride::find($rideId)->offered_driver_id);

        Sanctum::actingAs($first->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/accept")->assertUnprocessable();
    }

    public function test_private_drivers_get_rides_only_when_enabled(): void
    {
        $private = Driver::factory()->private()->onlineAt(32.0755, 34.7749)->create();
        $dispatcher = app(Dispatcher::class);
        $pickup = new \App\Services\Geo\Point(32.0753, 34.7748);

        $this->assertNull($dispatcher->nearestDriver($pickup));

        Setting::put('private_drivers_enabled', true);
        $this->assertSame($private->id, $dispatcher->nearestDriver($pickup)?->id);
    }

    public function test_offline_pending_stale_far_and_busy_drivers_are_skipped(): void
    {
        $pickup = new \App\Services\Geo\Point(32.0753, 34.7748);
        Driver::factory()->create(); // offline
        Driver::factory()->pending()->onlineAt(32.0754, 34.7748)->create();
        Driver::factory()->onlineAt(31.7683, 35.2137)->create(); // Jerusalem, too far
        $stale = Driver::factory()->onlineAt(32.0754, 34.7749)->create();
        $stale->forceFill(['location_updated_at' => now()->subMinutes(5)])->save();

        $busy = Driver::factory()->onlineAt(32.0754, 34.7750)->create();
        Sanctum::actingAs(User::factory()->create());
        $rideId = $this->postJson('/api/v1/rides', $this->trip)->json('data.id');
        Sanctum::actingAs($busy->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/accept")->assertOk();

        $this->assertNull(app(Dispatcher::class)->nearestDriver($pickup));
    }

    public function test_passenger_cannot_see_or_cancel_someone_elses_ride(): void
    {
        Driver::factory()->onlineAt(32.0755, 34.7749)->create();
        Sanctum::actingAs(User::factory()->create());
        $rideId = $this->postJson('/api/v1/rides', $this->trip)->json('data.id');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/rides/{$rideId}")->assertNotFound();
        $this->postJson("/api/v1/rides/{$rideId}/cancel")->assertNotFound();
    }

    public function test_passenger_can_cancel_and_only_one_active_ride(): void
    {
        Driver::factory()->onlineAt(32.0755, 34.7749)->create();
        Sanctum::actingAs(User::factory()->create());
        $rideId = $this->postJson('/api/v1/rides', $this->trip)->json('data.id');

        $this->postJson('/api/v1/rides', $this->trip)->assertUnprocessable();

        $this->postJson("/api/v1/rides/{$rideId}/cancel", ['reason' => 'שיניתי תוכניות'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelled_by', 'passenger');
    }

    public function test_driver_application_and_approval_gate(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        \Illuminate\Support\Facades\Storage::fake('local');
        $form = [
            'name' => 'יוסי כהן',
            'type' => 'taxi',
            'id_number' => '123456789',
            'license_number' => '7654321',
            'license_issued_at' => '2015-05-01',
            'taxi_license_number' => '55555',
            'vehicle_make' => 'Toyota',
            'vehicle_model' => 'Corolla',
            'vehicle_color' => 'לבן',
            'vehicle_year' => 2021,
            'plate_number' => '12-345-67',
            'insurance_expires_at' => now()->addYear()->toDateString(),
        ];

        // Both sides of the licence are required.
        $this->postJson('/api/v1/driver/apply', $form)->assertUnprocessable()
            ->assertJsonValidationErrors(['license_front', 'license_back']);

        $this->post('/api/v1/driver/apply', $form + [
            'license_front' => \Illuminate\Http\UploadedFile::fake()->image('front.jpg'),
            'license_back' => \Illuminate\Http\UploadedFile::fake()->image('back.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.has_license_photos', true);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($user->fresh()->driver->license_front_path);

        // Re-applying keeps the photos already on file.
        $this->postJson('/api/v1/driver/apply', $form)->assertSuccessful();

        // Pending drivers cannot go online.
        $this->postJson('/api/v1/driver/online', ['online' => true])->assertUnprocessable();

        $user->driver->forceFill(['status' => 'approved'])->save();
        $this->postJson('/api/v1/driver/online', ['online' => true])->assertOk()->assertJsonPath('data.is_online', true);
        $this->postJson('/api/v1/driver/location', ['lat' => 32.08, 'lng' => 34.78])->assertOk();
    }

    public function test_taxi_application_requires_taxi_license(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/driver/apply', ['type' => 'taxi'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['taxi_license_number', 'vehicle_make']);
    }

    public function test_estimate_returns_fare_in_agorot(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/rides/estimate', $this->trip)
            ->assertOk()
            ->assertJsonStructure(['distance_m', 'duration_s', 'fare', 'currency'])
            ->assertJsonPath('currency', 'ILS');
    }

    public function test_blocked_user_is_refused(): void
    {
        $user = User::factory()->create(['blocked_at' => now()]);
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/me')->assertForbidden();
    }
}
