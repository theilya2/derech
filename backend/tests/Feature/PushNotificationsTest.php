<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\PushToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PushNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private array $trip = [
        'pickup' => ['lat' => 32.0753, 'lng' => 34.7748, 'address' => 'דיזנגוף סנטר'],
        'dropoff' => ['lat' => 32.0745, 'lng' => 34.7920, 'address' => 'עזריאלי'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeExpo(['status' => 'ok', 'id' => 'x']);
    }

    private function fakeExpo(array $ticket): void
    {
        // A fresh factory, so a test can replace the default answer.
        Http::swap(new Factory);
        Http::fake(['exp.host/*' => Http::response(['data' => [$ticket]])]);
    }

    private function token(User $user, string $app): string
    {
        $token = 'ExponentPushToken['.$app.'-'.$user->id.']';
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/push-token', ['token' => $token, 'app' => $app])->assertOk();

        return $token;
    }

    /** @return list<array{to: string, title: string}> */
    private function sent(): array
    {
        return collect(Http::recorded())
            ->flatMap(fn (array $pair) => $pair[0]->data())
            ->map(fn (array $m) => ['to' => $m['to'], 'title' => $m['title'], 'channel' => $m['channelId'] ?? null])
            ->values()->all();
    }

    private function titlesTo(string $token): array
    {
        return collect($this->sent())->where('to', $token)->pluck('title')->values()->all();
    }

    public function test_apps_register_and_remove_their_token(): void
    {
        $user = User::factory()->create();
        $token = $this->token($user, 'passenger');
        $this->assertDatabaseHas('push_tokens', ['user_id' => $user->id, 'app' => 'passenger', 'token' => $token]);

        // Same phone, another account: the token moves.
        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/push-token', ['token' => $token, 'app' => 'passenger'])->assertOk();
        $this->assertSame(1, PushToken::count());
        $this->assertSame($other->id, PushToken::first()->user_id);

        $this->deleteJson('/api/v1/push-token', ['token' => $token])->assertOk();
        $this->assertSame(0, PushToken::count());

        $this->postJson('/api/v1/push-token', ['token' => 'not-a-token', 'app' => 'passenger'])->assertUnprocessable();
        $this->postJson('/api/v1/push-token', ['token' => $token, 'app' => 'admin'])->assertUnprocessable();
    }

    public function test_a_ride_notifies_the_driver_and_the_passenger_at_each_step(): void
    {
        $a = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        $b = Driver::factory()->onlineAt(32.0800, 34.7800)->create();
        $passenger = User::factory()->create();
        $tA = $this->token($a->user, 'driver');
        $tB = $this->token($b->user, 'driver');
        $tP = $this->token($passenger, 'passenger');

        Sanctum::actingAs($passenger);
        $rideId = $this->postJson('/api/v1/rides', $this->trip)->assertCreated()->json('data.id');

        $this->assertSame(['בקשת נסיעה חדשה'], $this->titlesTo($tA));
        $this->assertSame(['בקשת נסיעה חדשה'], $this->titlesTo($tB));
        $this->assertSame('ride_requests', collect($this->sent())->firstWhere('to', $tA)['channel']);

        Sanctum::actingAs($a->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/bid", ['amount' => 4500])->assertOk();
        Sanctum::actingAs($b->user);
        $bidB = $this->postJson("/api/v1/driver/rides/{$rideId}/bid", ['amount' => 3800])->json('data.id');

        // Two offers within seconds: one notification.
        $this->assertSame(['הצעת מחיר חדשה'], $this->titlesTo($tP));

        Sanctum::actingAs($passenger);
        $this->postJson("/api/v1/rides/{$rideId}/bids/{$bidB}/accept")->assertOk();
        $this->assertContains('הנוסע בחר בך', $this->titlesTo($tB));
        $this->assertNotContains('הנוסע בחר בך', $this->titlesTo($tA));
        $this->assertContains('נמצא נהג', $this->titlesTo($tP));

        Sanctum::actingAs($b->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/status", ['status' => 'arrived'])->assertOk();
        $this->postJson("/api/v1/driver/rides/{$rideId}/status", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/v1/driver/rides/{$rideId}/status", ['status' => 'completed'])->assertOk();

        $this->assertSame(['הצעת מחיר חדשה', 'נמצא נהג', 'הנהג הגיע', 'הנסיעה הסתיימה'], $this->titlesTo($tP));
        // Passenger notifications never go to the driver app and the other way round.
        $this->assertTrue(collect($this->sent())->every(fn ($m) => in_array($m['to'], [$tA, $tB, $tP], true)));
    }

    public function test_a_driver_cancel_tells_the_passenger_only(): void
    {
        $driver = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        $passenger = User::factory()->create();
        $tD = $this->token($driver->user, 'driver');
        $tP = $this->token($passenger, 'passenger');

        Sanctum::actingAs($passenger);
        $rideId = $this->postJson('/api/v1/rides', $this->trip)->json('data.id');
        Sanctum::actingAs($driver->user);
        $bid = $this->postJson("/api/v1/driver/rides/{$rideId}/bid", ['amount' => 4000])->json('data.id');
        Sanctum::actingAs($passenger);
        $this->postJson("/api/v1/rides/{$rideId}/bids/{$bid}/accept")->assertOk();
        Sanctum::actingAs($driver->user);
        $this->postJson("/api/v1/driver/rides/{$rideId}/cancel")->assertOk();

        $this->assertContains('הנסיעה בוטלה', $this->titlesTo($tP));
        $this->assertNotContains('הנוסע ביטל את הנסיעה', $this->titlesTo($tD));
    }

    public function test_nothing_is_sent_without_tokens(): void
    {
        Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/rides', $this->trip)->assertCreated();

        Http::assertNothingSent();
    }

    public function test_a_removed_app_loses_its_token(): void
    {
        $this->fakeExpo(['status' => 'error', 'message' => 'not registered', 'details' => ['error' => 'DeviceNotRegistered']]);

        $driver = Driver::factory()->onlineAt(32.0760, 34.7750)->create();
        $this->token($driver->user, 'driver');

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/rides', $this->trip)->assertCreated();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'exp.host'));
        $this->assertSame(0, PushToken::count());
    }
}
