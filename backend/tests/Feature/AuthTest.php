<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $phone = '050-1234567', string $password = 'sisma1234')
    {
        return $this->postJson('/api/v1/auth/register', ['phone' => $phone, 'name' => 'דנה', 'password' => $password]);
    }

    public function test_register_creates_user_and_returns_token(): void
    {
        $token = $this->register()
            ->assertCreated()
            ->assertJsonPath('is_new', true)
            ->assertJsonPath('user.name', 'דנה')
            ->assertJsonPath('user.phone', '+972501234567')
            ->json('token');

        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.phone', '+972501234567');
        $this->assertNotSame('sisma1234', User::first()->password);
    }

    public function test_login_with_phone_and_password(): void
    {
        $this->register();

        $this->postJson('/api/v1/auth/login', ['phone' => '+972 50 123 4567', 'password' => 'sisma1234'])
            ->assertOk()
            ->assertJsonPath('is_new', false)
            ->assertJsonStructure(['token']);
    }

    public function test_wrong_password_and_unknown_phone_get_the_same_answer(): void
    {
        $this->register();

        $wrong = $this->postJson('/api/v1/auth/login', ['phone' => '0501234567', 'password' => 'nope12345'])
            ->assertUnprocessable()->json('errors.phone.0');
        $unknown = $this->postJson('/api/v1/auth/login', ['phone' => '0509999999', 'password' => 'nope12345'])
            ->assertUnprocessable()->json('errors.phone.0');

        $this->assertSame($wrong, $unknown);
    }

    public function test_phone_alone_never_signs_in(): void
    {
        User::factory()->create(['phone' => '+972501234567', 'password' => null]);

        $this->postJson('/api/v1/auth/login', ['phone' => '0501234567'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['phone' => '0501234567', 'password' => ''])->assertUnprocessable();
        $this->postJson('/api/v1/auth/code', ['phone' => '0501234567'])->assertNotFound();
        $this->postJson('/api/v1/auth/verify', ['phone' => '0501234567'])->assertNotFound();
    }

    public function test_registered_number_cannot_be_taken_over_by_registering_again(): void
    {
        $this->register();

        $this->register('0501234567', 'other-pass-99')->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson('/api/v1/auth/login', ['phone' => '0501234567', 'password' => 'other-pass-99'])->assertUnprocessable();
    }

    public function test_short_password_is_rejected(): void
    {
        $this->register('0501234567', '1234')->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_invalid_phone_is_rejected(): void
    {
        $this->register('03-1234567')->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_blocked_user_cannot_sign_in(): void
    {
        $this->register();
        User::first()->forceFill(['blocked_at' => now()])->save();

        $this->postJson('/api/v1/auth/login', ['phone' => '0501234567', 'password' => 'sisma1234'])->assertUnprocessable();
    }

    public function test_change_password_signs_out_other_devices(): void
    {
        $first = $this->register()->json('token');
        $second = $this->postJson('/api/v1/auth/login', ['phone' => '0501234567', 'password' => 'sisma1234'])->json('token');

        $this->withToken($second)->postJson('/api/v1/me/password', ['current_password' => 'wrong-one', 'password' => 'hadasha5678'])
            ->assertUnprocessable();
        $this->withToken($second)->postJson('/api/v1/me/password', ['current_password' => 'sisma1234', 'password' => 'hadasha5678'])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($first)->getJson('/api/v1/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($second)->getJson('/api/v1/me')->assertOk();
        $this->postJson('/api/v1/auth/login', ['phone' => '0501234567', 'password' => 'hadasha5678'])->assertOk();
    }

    public function test_password_guessing_is_limited_per_phone_whatever_the_spelling(): void
    {
        $this->register();
        $spellings = ['0501234567', '050-1234567', '+972501234567', '972 50 123 4567', '00501234567'];
        $statuses = [];
        for ($i = 0; $i < 12; $i++) {
            // A new client address each time, so only the per-phone limit applies.
            $statuses[] = $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->postJson('/api/v1/auth/login', ['phone' => $spellings[$i % 5], 'password' => "guess{$i}xx"])
                ->status();
        }

        $this->assertSame(10, count(array_filter($statuses, fn ($s) => $s === 422)));
        $this->assertSame(429, end($statuses));
    }
}
