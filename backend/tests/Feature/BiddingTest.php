<?php

namespace Tests\Feature;

use App\Models\AdminAlert;
use App\Models\Driver;
use App\Models\Ride;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BiddingTest extends TestCase
{
    use RefreshDatabase;

    private array $trip = [
        'pickup' => ['lat' => 32.0753, 'lng' => 34.7748, 'address' => 'דיזנגוף סנטר'],
        'dropoff' => ['lat' => 32.0745, 'lng' => 34.7920, 'address' => 'עזריאלי'],
    ];

    private function book(User $passenger, array $extra = []): int
    {
        Sanctum::actingAs($passenger);

        return $this->postJson('/api/v1/rides', $this->trip + $extra)->assertCreated()->json('data.id');
    }

    public function test_nearby_drivers_bid_and_the_passenger_picks_one(): void
    {
        $a = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        $b = Driver::factory()->onlineAt(32.0800, 34.7800)->create();
        $far = Driver::factory()->onlineAt(32.1800, 34.9000)->create(); // ~15 km away
        $passenger = User::factory()->create();
        $rideId = $this->book($passenger);

        Sanctum::actingAs($far->user);
        $this->getJson('/api/v1/driver/open-rides')->assertJsonCount(0, 'data');

        Sanctum::actingAs($a->user);
        $this->getJson('/api/v1/driver/open-rides')->assertJsonPath('data.0.id', $rideId);
        $this->postJson("/api/v1/driver/rides/{$rideId}/bid", ['amount' => 4500])->assertOk();

        Sanctum::actingAs($b->user);
        $bidB = $this->postJson("/api/v1/driver/rides/{$rideId}/bid", ['amount' => 3800])->json('data.id');

        Sanctum::actingAs($passenger);
        $this->getJson("/api/v1/rides/{$rideId}/bids")
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.amount', 3800);

        $this->postJson("/api/v1/rides/{$rideId}/bids/{$bidB}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.agreed_fare', 3800)
            ->assertJsonPath('data.driver.id', $b->id);

        Sanctum::actingAs($b->user);
        $this->getJson('/api/v1/driver/open-rides')->assertJsonPath('assigned_ride_id', $rideId);
        foreach (['arrived', 'in_progress', 'completed'] as $s) {
            $this->postJson("/api/v1/driver/rides/{$rideId}/status", ['status' => $s])->assertOk();
        }
        $this->assertSame(3800, Ride::find($rideId)->final_fare);

        // The other driver's offer is closed.
        Sanctum::actingAs($a->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/bid", ['amount' => 3000])->assertUnprocessable();
    }

    public function test_radius_comes_from_the_admin_setting(): void
    {
        Setting::put('bid_radius_km', 1);
        $d = Driver::factory()->onlineAt(32.0900, 34.7748)->create(); // ~1.6 km north
        $rideId = $this->book(User::factory()->create());

        Sanctum::actingAs($d->user);
        $this->getJson('/api/v1/driver/open-rides')->assertJsonCount(0, 'data');

        Setting::put('bid_radius_km', 3);
        $this->getJson('/api/v1/driver/open-rides')->assertJsonPath('data.0.id', $rideId);
    }

    public function test_no_offers_in_the_window_means_no_driver(): void
    {
        $rideId = $this->book(User::factory()->create());

        $this->travel(61)->seconds();
        $this->artisan('rides:expire-offers')->assertSuccessful();

        $this->assertSame('no_driver', Ride::find($rideId)->status->value);
    }

    public function test_booked_ride_gets_a_driver_and_starts_before_its_time(): void
    {
        $d = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        $passenger = User::factory()->create();
        $at = now()->addHours(10)->startOfMinute();
        $rideId = $this->book($passenger, ['scheduled_at' => $at->toIso8601String()]);

        // A booked ride doesn't block booking a ride now.
        Sanctum::actingAs($passenger);
        $this->getJson('/api/v1/rides/current')->assertJsonPath('data', null);
        $this->getJson('/api/v1/rides/upcoming')->assertJsonPath('data.0.id', $rideId);

        Sanctum::actingAs($d->user);
        $bid = $this->postJson("/api/v1/driver/rides/{$rideId}/bid", ['amount' => 6000])->json('data.id');

        Sanctum::actingAs($passenger);
        $this->postJson("/api/v1/rides/{$rideId}/bids/{$bid}/accept")->assertJsonPath('data.status', 'scheduled');

        // The driver is still free for rides now.
        Sanctum::actingAs($d->user);
        $this->getJson('/api/v1/driver/rides/scheduled')->assertJsonPath('data.0.id', $rideId);
        $this->getJson('/api/v1/driver/open-rides')->assertJsonPath('assigned_ride_id', null);

        $this->travelTo($at->copy()->subMinutes(25));
        Driver::query()->update(['location_updated_at' => now()]);
        $this->artisan('rides:expire-offers')->assertSuccessful();
        $this->assertSame('accepted', Ride::find($rideId)->status->value);
    }

    public function test_scheduled_time_must_be_ahead(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/rides', $this->trip + ['scheduled_at' => now()->addMinutes(10)->toIso8601String()])
            ->assertJsonValidationErrors('scheduled_at');
        $this->postJson('/api/v1/rides', $this->trip + ['scheduled_at' => now()->addHours(5)->toIso8601String()])
            ->assertJsonValidationErrors('scheduled_at');
    }

    public function test_cancelling_soon_after_being_chosen_is_free(): void
    {
        [$rideId, $d] = $this->chosenRide();
        $this->travel(5)->minutes();

        Sanctum::actingAs($d->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/cancel")->assertOk();

        $this->assertSame('cancelled', Ride::find($rideId)->status->value);
        $this->assertSame(0, $d->fresh()->warnings_count);
        $this->assertSame(0, AdminAlert::count());
    }

    public function test_late_cancel_warns_and_the_second_warning_suspends(): void
    {
        [$rideId, $d] = $this->chosenRide();
        $this->travel(25)->minutes();
        Sanctum::actingAs($d->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/cancel")->assertOk();

        $this->assertSame(1, $d->fresh()->warnings_count);
        $this->assertSame('approved', $d->fresh()->status->value);
        $this->assertSame('driver_warning', AdminAlert::sole()->type);

        // Second breach: doesn't mark "arrived" in time.
        Driver::query()->update(['location_updated_at' => now()]);
        [$ride2] = $this->chosenRide($d);
        $this->travel(45)->minutes();
        $this->artisan('rides:expire-offers');

        $this->assertSame('cancelled', Ride::find($ride2)->status->value);
        $this->assertSame('suspended', $d->fresh()->status->value);
        $this->assertFalse($d->fresh()->is_online);
        $this->assertSame(1, AdminAlert::where('type', 'driver_suspended')->where('driver_id', $d->id)->count());
    }

    public function test_driver_who_does_not_arrive_in_time_gets_a_warning(): void
    {
        [$rideId, $d] = $this->chosenRide();

        $this->travel(15)->minutes();
        $this->artisan('rides:expire-offers');
        $this->assertSame('accepted', Ride::find($rideId)->status->value);

        $this->travel(30)->minutes();
        $this->artisan('rides:expire-offers');
        $this->assertSame('cancelled', Ride::find($rideId)->status->value);
        $this->assertSame(1, $d->fresh()->warnings_count);
    }

    public function test_booked_ride_cancel_is_free_until_six_hours_before(): void
    {
        $d = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        $passenger = User::factory()->create();
        $at = now()->addHours(10);
        $rideId = $this->book($passenger, ['scheduled_at' => $at->toIso8601String()]);
        Sanctum::actingAs($d->user);
        $bid = $this->postJson("/api/v1/driver/rides/{$rideId}/bid", ['amount' => 6000])->json('data.id');
        Sanctum::actingAs($passenger);
        $this->postJson("/api/v1/rides/{$rideId}/bids/{$bid}/accept")->assertOk();

        // Offers closed 6 h before: a second driver can't bid any more after that.
        $this->travelTo($at->copy()->subHours(5));
        $late = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        Sanctum::actingAs($late->user);
        $this->getJson('/api/v1/driver/open-rides')->assertJsonCount(0, 'data');

        Sanctum::actingAs($d->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/cancel")->assertOk();
        $this->assertSame(1, $d->fresh()->warnings_count);
    }

    public function test_radius_zero_reaches_every_driver(): void
    {
        Setting::put('bid_radius_km', 0);
        $far = Driver::factory()->onlineAt(31.2500, 34.7900)->create(); // Beersheba
        $rideId = $this->book(User::factory()->create());

        Sanctum::actingAs($far->user);
        $this->getJson('/api/v1/driver/open-rides')->assertJsonPath('data.0.id', $rideId);
    }

    public function test_driver_chooses_all_rides_or_a_radius(): void
    {
        $far = Driver::factory()->onlineAt(32.1800, 34.9000)->create(); // ~15 km away
        $rideId = $this->book(User::factory()->create());

        Sanctum::actingAs($far->user);
        $this->getJson('/api/v1/driver/me')->assertJsonPath('data.ride_radius_km', 10)->assertJsonPath('data.ride_radius_is_default', true);
        $this->getJson('/api/v1/driver/open-rides')->assertJsonCount(0, 'data');

        $this->postJson('/api/v1/driver/preferences', ['ride_radius_km' => 0])->assertJsonPath('data.ride_radius_km', 0);
        $this->getJson('/api/v1/driver/open-rides')->assertJsonPath('data.0.id', $rideId);

        $this->postJson('/api/v1/driver/preferences', ['ride_radius_km' => 5]);
        $this->getJson('/api/v1/driver/open-rides')->assertJsonCount(0, 'data');
    }

    public function test_passenger_cancel_rules(): void
    {
        // Still waiting for offers: the passenger may withdraw.
        $passenger = User::factory()->create();
        $open = $this->book($passenger);
        Sanctum::actingAs($passenger);
        $this->getJson("/api/v1/rides/{$open}")->assertJsonPath('data.passenger_can_cancel', true);
        $this->postJson("/api/v1/rides/{$open}/cancel")->assertOk();

        // Immediate ride with a chosen driver: no cancelling.
        [$rideId] = $this->chosenRide();
        Sanctum::actingAs(Ride::find($rideId)->passenger);
        $this->getJson("/api/v1/rides/{$rideId}")->assertJsonPath('data.passenger_can_cancel', false);
        $this->postJson("/api/v1/rides/{$rideId}/cancel")->assertUnprocessable();
        $this->assertSame('accepted', Ride::find($rideId)->status->value);

        // Booked ride: until 6 h before.
        $d = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        $at = now()->addHours(10);
        $booked = $this->book($passenger, ['scheduled_at' => $at->toIso8601String()]);
        Sanctum::actingAs($d->user);
        $bid = $this->postJson("/api/v1/driver/rides/{$booked}/bid", ['amount' => 6000])->json('data.id');
        Sanctum::actingAs($passenger);
        $this->postJson("/api/v1/rides/{$booked}/bids/{$bid}/accept")->assertOk();
        $this->travelTo($at->copy()->subHours(5));
        $this->postJson("/api/v1/rides/{$booked}/cancel")->assertUnprocessable();
        $this->travelBack();

        $booked2 = $this->book($passenger, ['scheduled_at' => $at->toIso8601String()]);
        Sanctum::actingAs($d->user);
        $bid = $this->postJson("/api/v1/driver/rides/{$booked2}/bid", ['amount' => 6000])->json('data.id');
        Sanctum::actingAs($passenger);
        $this->postJson("/api/v1/rides/{$booked2}/bids/{$bid}/accept")->assertOk();
        $this->postJson("/api/v1/rides/{$booked2}/cancel")->assertOk();
    }

    public function test_bit_payment_and_no_card(): void
    {
        $passenger = User::factory()->create();
        Sanctum::actingAs($passenger);
        $this->postJson('/api/v1/rides', $this->trip + ['payment_method' => 'card'])->assertUnprocessable();

        $d = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        $rideId = $this->book($passenger, ['payment_method' => 'bit']);
        Sanctum::actingAs($d->user);
        $bid = $this->postJson("/api/v1/driver/rides/{$rideId}/bid", ['amount' => 4500])->json('data.id');
        Sanctum::actingAs($passenger);
        $this->postJson("/api/v1/rides/{$rideId}/bids/{$bid}/accept")->assertJsonPath('data.payment_method', 'bit');
        Sanctum::actingAs($d->user);
        foreach (['arrived', 'in_progress', 'completed'] as $status) {
            $this->postJson("/api/v1/driver/rides/{$rideId}/status", ['status' => $status])->assertOk();
        }
        $ride = Ride::find($rideId);
        $this->assertSame(4500, $ride->final_fare);
        $this->assertSame('paid', $ride->payment_status);
    }

    public function test_passenger_chooses_taxi_or_private_car(): void
    {
        $taxi = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        $private = Driver::factory()->onlineAt(32.0760, 34.7750)->create(['type' => 'private']);
        $passenger = User::factory()->create();
        Sanctum::actingAs($passenger);

        // Off by default: no private option, and private drivers see nothing.
        $this->postJson('/api/v1/rides/estimate', $this->trip)->assertJsonPath('private_drivers_enabled', false);
        $this->postJson('/api/v1/rides', $this->trip + ['vehicle_type' => 'private'])->assertUnprocessable();

        Setting::put('private_drivers_enabled', true);
        $this->postJson('/api/v1/rides/estimate', $this->trip)->assertJsonPath('private_drivers_enabled', true);
        $rideId = $this->book($passenger, ['vehicle_type' => 'private']);

        Sanctum::actingAs($private->user);
        $this->getJson('/api/v1/driver/open-rides')->assertJsonPath('data.0.id', $rideId);
        Sanctum::actingAs($taxi->user);
        $this->getJson('/api/v1/driver/open-rides')->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/driver/rides/{$rideId}/bid", ['amount' => 4000])->assertUnprocessable();
    }

    /** @return array{0:int, 1:Driver} */
    private function chosenRide(?Driver $d = null): array
    {
        $d ??= Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        $passenger = User::factory()->create();
        $rideId = $this->book($passenger);
        Sanctum::actingAs($d->user);
        $bid = $this->postJson("/api/v1/driver/rides/{$rideId}/bid", ['amount' => 4000])->json('data.id');
        Sanctum::actingAs($passenger);
        $this->postJson("/api/v1/rides/{$rideId}/bids/{$bid}/accept")->assertOk();

        return [$rideId, $d];
    }
}
