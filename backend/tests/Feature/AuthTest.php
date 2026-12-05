<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\Otp\OtpSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private ?string $sentCode = null;

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(OtpSender::class, new class($test) implements OtpSender
        {
            public function __construct(private $test) {}

            public function send(string $phone, string $code): void
            {
                $this->test->captureCode($code);
            }
        });
    }

    public function captureCode(string $code): void
    {
        $this->sentCode = $code;
    }

    public function test_login_with_sms_code_creates_user_and_returns_token(): void
    {
        $this->postJson('/api/v1/auth/code', ['phone' => '050-1234567'])
            ->assertOk()
            ->assertJsonPath('phone', '+972501234567');

        $this->assertNotNull($this->sentCode);

        $token = $this->postJson('/api/v1/auth/verify', [
            'phone' => '0501234567',
            'code' => $this->sentCode,
            'name' => 'דנה',
        ])->assertOk()
            ->assertJsonPath('is_new', true)
            ->assertJsonPath('user.name', 'דנה')
            ->json('token');

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.phone', '+972501234567');
    }

    public function test_wrong_code_is_rejected_and_code_cannot_be_reused(): void
    {
        $this->postJson('/api/v1/auth/code', ['phone' => '0501234567']);

        $this->postJson('/api/v1/auth/verify', ['phone' => '0501234567', 'code' => 'nope'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->postJson('/api/v1/auth/verify', ['phone' => '0501234567', 'code' => $this->sentCode])->assertOk();
        $this->postJson('/api/v1/auth/verify', ['phone' => '0501234567', 'code' => $this->sentCode])->assertUnprocessable();
    }

    public function test_invalid_phone_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/code', ['phone' => '03-1234567'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phone');
    }

    public function test_phone_alone_signs_in_when_codes_are_switched_off(): void
    {
        Setting::put('login_code_required', false);

        $this->postJson('/api/v1/auth/code', ['phone' => '0501234567'])
            ->assertOk()
            ->assertJsonPath('code_required', false);
        $this->assertNull($this->sentCode);

        $this->postJson('/api/v1/auth/verify', ['phone' => '0501234567'])
            ->assertOk()
            ->assertJsonPath('user.phone', '+972501234567');
    }

    public function test_codes_are_required_by_default(): void
    {
        $this->postJson('/api/v1/auth/code', ['phone' => '0501234567'])->assertJsonPath('code_required', true);
        $this->postJson('/api/v1/auth/verify', ['phone' => '0501234567'])->assertUnprocessable();
    }
}
