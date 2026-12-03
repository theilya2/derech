<?php

namespace Tests\Feature;

use App\Filament\Pages\PlatformSettings;
use App\Filament\Resources\Drivers\Pages\ListDrivers;
use App\Filament\Resources\Rides\Pages\ListRides;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Driver;
use App\Models\Setting;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_only_admins_with_password_can_open_the_panel(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin')->assertOk();
    }

    public function test_pages_render_in_hebrew(): void
    {
        Driver::factory()->pending()->create();
        $this->actingAs($this->admin);

        foreach (['/admin', '/admin/drivers', '/admin/rides', '/admin/users', '/admin/settings'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/drivers')->assertSee('ממתין לאישור');
    }

    public function test_admin_approves_and_suspends_a_driver(): void
    {
        $driver = Driver::factory()->pending()->create();
        $this->actingAs($this->admin);

        Livewire::test(ListDrivers::class)
            ->callAction(TestAction::make('approve')->table($driver));
        $this->assertSame('approved', $driver->fresh()->status->value);
        $this->assertNotNull($driver->fresh()->approved_at);

        $driver->forceFill(['is_online' => true])->save();
        Livewire::test(ListDrivers::class)
            ->callAction(TestAction::make('suspend')->table($driver), ['note' => 'ביטוח פג']);
        $fresh = $driver->fresh();
        $this->assertSame('suspended', $fresh->status->value);
        $this->assertFalse($fresh->is_online);
        $this->assertSame('ביטוח פג', $fresh->admin_note);
    }

    public function test_admin_blocks_a_user_and_their_tokens_are_revoked(): void
    {
        $user = User::factory()->create();
        $user->createToken('mobile');
        $this->actingAs($this->admin);

        Livewire::test(ListUsers::class)->callAction(TestAction::make('block')->table($user));

        $this->assertTrue($user->fresh()->isBlocked());
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_settings_turn_on_private_drivers_and_change_tariff(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(PlatformSettings::class)
            ->fillForm(['private_drivers_enabled' => true, 'base' => 10, 'per_km' => 2.5, 'per_minute' => 0.5, 'minimum' => 25])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Setting::get('private_drivers_enabled'));
        $this->assertSame(['base' => 1000, 'per_km' => 250, 'per_minute' => 50, 'minimum' => 2500], Setting::get('fare'));
    }

    public function test_rides_list_renders(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(ListRides::class)->assertOk();
    }
}
