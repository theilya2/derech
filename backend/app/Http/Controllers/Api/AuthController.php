<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Setting;
use App\Models\User;
use App\Services\Otp\OtpService;
use App\Services\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private OtpService $otp) {}

    public function requestCode(Request $request): JsonResponse
    {
        $phone = $this->phone($request);

        if (! self::codeRequired($phone)) {
            return response()->json(['message' => 'ok', 'phone' => $phone, 'code_required' => false]);
        }

        $this->otp->issue($phone);

        return response()->json(['message' => __('rides.otp_sent'), 'phone' => $phone, 'code_required' => true]);
    }

    public function verifyCode(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        $request->validate([
            'code' => [self::codeRequired($phone) ? 'required' : 'nullable', 'string', 'max:10'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);

        if (self::codeRequired($phone) && ! $this->otp->verify($phone, $request->string('code'))) {
            throw ValidationException::withMessages(['code' => __('rides.otp_invalid')]);
        }

        $user = User::firstOrCreate(['phone' => $phone], ['role' => UserRole::Passenger, 'name' => $request->input('name')]);

        if ($user->isBlocked()) {
            throw ValidationException::withMessages(['phone' => __('rides.account_blocked')]);
        }

        $user->forceFill(['phone_verified_at' => $user->phone_verified_at ?? now()])->save();

        return response()->json([
            'token' => $user->createToken($request->input('device_name', 'mobile'))->plainTextToken,
            'user' => new UserResource($user),
            'is_new' => $user->wasRecentlyCreated,
        ]);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function update(Request $request): UserResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'email' => ['sometimes', 'nullable', 'email', 'max:150', 'unique:users,email,'.$request->user()->id],
            'locale' => ['sometimes', 'in:he,en,ru,ar'],
            'fcm_token' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $request->user()->update($data);

        return new UserResource($request->user());
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'ok']);
    }

    /**
     * Admin switch: with codes off, a phone number alone signs in (testing only, until SMS is connected).
     * Admin accounts always need a code.
     */
    private static function codeRequired(string $phone): bool
    {
        return (bool) Setting::get('login_code_required', true)
            || User::where('phone', $phone)->where('role', UserRole::Admin->value)->exists();
    }

    private function phone(Request $request): string
    {
        $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $phone = PhoneNumber::normalize($request->string('phone'));

        if (! $phone) {
            throw ValidationException::withMessages(['phone' => __('rides.phone_invalid')]);
        }

        return $phone;
    }
}
