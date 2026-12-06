<?php

namespace Tests\Feature;

use App\Filament\Pages\PlatformSettings;
use App\Filament\Resources\Drivers\Pages\ListDrivers;
use App\Models\AdminAlert;
use App\Models\Driver;
use App\Models\DriverCharge;
use App\Models\Ride;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\DriverBilling;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class DriverBillingTest extends TestCase
{
    use RefreshDatabase;

    private function enable(int $subscription = 10000, float $pct = 10, int $limit = 0): void
    {
        DriverBilling::setEnabled(true);
        Setting::put('driver_subscription', $subscription);
        Setting::put('driver_commission_percent', $pct);
        Setting::put('driver_debt_limit', $limit);
    }

    /** A ride on its last step for this driver, at an agreed price. */
    private function rideInProgress(Driver $driver, int $fare = 5000): Ride
    {
        $ride = Ride::create([
            'passenger_id' => User::factory()->create()->id,
            'pickup_lat' => 32.07, 'pickup_lng' => 34.77, 'dropoff_lat' => 32.08, 'dropoff_lng' => 34.79,
            'estimated_distance_m' => 2000, 'estimated_duration_s' => 600, 'estimated_fare' => $fare,
        ]);
        $ride->forceFill(['status' => 'in_progress', 'driver_id' => $driver->id, 'agreed_fare' => $fare, 'accepted_at' => now(), 'started_at' => now()])->save();

        return $ride;
    }

    private function complete(Driver $driver, Ride $ride): void
    {
        Sanctum::actingAs($driver->user);
        $this->postJson("/api/v1/driver/rides/{$ride->id}/status", ['status' => 'completed'])->assertOk();
    }

    public function test_billing_is_off_by_default_and_charges_nothing(): void
    {
        $driver = Driver::factory()->create();
        $this->complete($driver, $this->rideInProgress($driver));

        $this->assertSame(0, app(DriverBilling::class)->chargeSubscriptions(now()->addMonth()));
        $this->assertSame(0, DriverCharge::count());

        Sanctum::actingAs($driver->user);
        $this->getJson('/api/v1/driver/me')->assertJsonPath('data.billing.enabled', false)->assertJsonPath('data.billing.balance', 0);
    }

    public function test_commission_is_charged_once_when_a_ride_completes(): void
    {
        $this->enable(pct: 12.5);
        $driver = Driver::factory()->create();
        $ride = $this->rideInProgress($driver, 4000);
        $this->complete($driver, $ride);

        $this->assertSame(500, $driver->balance());
        $this->assertNull(app(DriverBilling::class)->chargeCommission($ride->fresh())); // not twice

        $this->getJson('/api/v1/driver/billing')
            ->assertOk()
            ->assertJsonPath('data.balance', 500)
            ->assertJsonPath('data.entries.0.type', 'commission')
            ->assertJsonPath('data.entries.0.ride_id', $ride->id);
    }

    public function test_subscription_starts_the_month_after_switching_on_and_after_approval(): void
    {
        Carbon::setTestNow('2026-12-06 10:00:00');
        $old = Driver::factory()->create(['approved_at' => now()->subMonths(2)]);
        $this->enable(subscription: 9900);
        $billing = app(DriverBilling::class);

        $this->assertSame(0, $billing->chargeSubscriptions()); // switched on mid-December

        Carbon::setTestNow('2026-12-20 10:00:00');
        $new = Driver::factory()->create(['approved_at' => now()]);
        Driver::factory()->pending()->create();

        Carbon::setTestNow('2027-01-01 00:30:00'); // 02:30 in Israel
        $this->assertSame(2, $billing->chargeSubscriptions());
        $this->assertSame(0, $billing->chargeSubscriptions()); // once a month
        $this->assertSame(9900, $old->balance());
        $this->assertSame(9900, $new->balance());
        $this->assertSame('2027-01', DriverCharge::first()->period);
    }

    public function test_driver_over_the_debt_limit_is_taken_offline_until_paying(): void
    {
        $this->enable(pct: 20, limit: 1500);
        $driver = Driver::factory()->onlineAt(32.07, 34.77)->create();
        $this->complete($driver, $this->rideInProgress($driver, 5000)); // owes 10
        $this->assertTrue($driver->fresh()->is_online);

        $this->complete($driver, $this->rideInProgress($driver, 5000)); // owes 20 > 15
        $this->assertFalse($driver->fresh()->is_online);
        $this->assertSame(1, AdminAlert::where('type', 'driver_debt')->count());

        $this->postJson('/api/v1/driver/online', ['online' => true])->assertUnprocessable();
        $this->getJson('/api/v1/driver/me')->assertJsonPath('data.billing.blocked', true);

        app(DriverBilling::class)->recordPayment($driver, 2000, 'ביט');
        $this->postJson('/api/v1/driver/online', ['online' => true])->assertOk();
        $this->assertSame(0, $driver->balance());
    }

    public function test_admin_sets_billing_and_records_payments(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(PlatformSettings::class)
            ->fillForm(['driver_billing_enabled' => true, 'driver_subscription' => 99, 'driver_commission_percent' => 7.5, 'driver_debt_limit' => 300, 'driver_pay_instructions' => 'ביט למספר 050'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(DriverBilling::enabled());
        $this->assertSame(9900, DriverBilling::subscription());
        $this->assertSame(7.5, DriverBilling::commissionPercent());
        $this->assertSame(30000, DriverBilling::debtLimit());
        $this->assertNotNull(DriverBilling::enabledSince());

        $driver = Driver::factory()->create();
        app(DriverBilling::class)->adjust($driver, 5000, 'בדיקה');

        Livewire::test(ListDrivers::class)
            ->assertSee('₪50.00')
            ->callAction(TestAction::make('payment')->table($driver), ['amount' => 30, 'note' => 'מזומן'])
            ->callAction(TestAction::make('adjust')->table($driver), ['direction' => 'credit', 'amount' => 5, 'note' => 'הנחה']);

        $this->assertSame(1500, $driver->balance());
        $this->assertSame($admin->id, DriverCharge::where('type', 'payment')->first()->created_by);

        $this->get('/admin/driver-billing')->assertOk()->assertSee('מזומן')->assertSee('הנחה');
    }
}
