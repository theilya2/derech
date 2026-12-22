<?php

namespace Tests\Feature;

use App\Filament\Resources\Drivers\Pages\EditDriver;
use App\Filament\Resources\Drivers\Pages\ListDrivers;
use App\Http\Resources\DriverResource;
use App\Models\Driver;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class DriverNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_driver_gets_a_number_at_signup_and_keeps_it(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $form = [
            'name' => 'נהג', 'type' => 'private', 'id_number' => '123456782', 'license_number' => '1234567',
            'license_issued_at' => '2015-01-01', 'vehicle_make' => 'טויוטה', 'vehicle_model' => 'קורולה',
            'vehicle_color' => 'לבן', 'vehicle_year' => 2022, 'plate_number' => '12-345-67',
            'insurance_expires_at' => now()->addYear()->toDateString(),
        ];
        $photos = ['license_front' => UploadedFile::fake()->image('f.jpg'), 'license_back' => UploadedFile::fake()->image('b.jpg')];

        // A number sent by the client is ignored.
        $number = $this->post('/api/v1/driver/apply', $form + $photos + ['driver_number' => '111111'], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.driver_number');
        $this->assertMatchesRegularExpression('/^[1-9]\d{5}$/', $number);
        $this->assertNotSame('111111', $number);

        // Applying again, approval and switching to a taxi don't change it.
        $this->postJson('/api/v1/driver/apply', $form)->assertSuccessful()->assertJsonPath('data.driver_number', $number);
        $user->fresh()->driver->forceFill(['status' => 'approved', 'type' => 'taxi'])->save();
        $this->assertSame($number, $user->fresh()->driver->driver_number);
    }

    public function test_licensed_taxi_has_no_number_until_changed_to_private(): void
    {
        $driver = Driver::factory()->create();
        $this->assertNull($driver->fresh()->driver_number);

        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(EditDriver::class, ['record' => $driver->id])
            ->fillForm(['type' => 'private'])->call('save')->assertHasNoFormErrors();
        $this->assertNotNull($driver->fresh()->driver_number);
    }

    public function test_admin_finds_a_driver_by_number_and_passengers_never_see_it(): void
    {
        [$a, $b] = Driver::factory()->private()->count(2)->create();
        $this->assertNotSame($a->driver_number, $b->driver_number);

        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(ListDrivers::class)->searchTable($a->driver_number)
            ->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b]);
        $this->get("/admin/drivers/{$a->id}/edit")->assertOk()->assertSee('מספר נהג (קבוע)');

        $this->assertArrayNotHasKey('driver_number', (new DriverResource($a))->toArray(new Request));
    }

    public function test_migration_gives_numbers_to_existing_private_drivers_only(): void
    {
        $private = Driver::factory()->private()->create();
        $taxi = Driver::factory()->create();
        $migration = require database_path('migrations/2026_12_22_170000_add_driver_number_to_drivers.php');
        $migration->down();
        $migration->up();

        $this->assertMatchesRegularExpression('/^\d{6}$/', DB::table('drivers')->where('id', $private->id)->value('driver_number'));
        $this->assertNull(DB::table('drivers')->where('id', $taxi->id)->value('driver_number'));
    }
}
