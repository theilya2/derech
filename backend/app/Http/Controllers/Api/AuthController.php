<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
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
        [$field, $to] = $this->destination($request);
        $this->otp->issue($to);

        return response()->json([
            'message' => __($field === 'email' ? 'rides.otp_sent_email' : 'rides.otp_sent'),
            $field => $to,
        ]);
    }

    public function verifyCode(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:10'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);
        [$field, $to] = $this->destination($request);

        if (! $this->otp->verify($to, $request->string('code'))) {
            throw ValidationException::withMessages(['code' => __('rides.otp_invalid')]);
        }

        $user = User::firstOrCreate([$field => $to], ['role' => UserRole::Passenger, 'name' => $request->input('name')]);

        if ($user->isBlocked()) {
            throw ValidationException::withMessages([$field => __('rides.account_blocked')]);
        }

        $verified = "{$field}_verified_at";
        $user->forceFill([$verified => $user->{$verified} ?? now()])->save();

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
     * Where the code goes: ['phone', '+9725…'] or ['email', 'a@b.com'].
     *
     * @return array{0: 'phone'|'email', 1: string}
     */
    private function destination(Request $request): array
    {
        if ($request->filled('email')) {
            $request->validate(['email' => ['required', 'email', 'max:150']]);

            return ['email', mb_strtolower(trim($request->string('email')))];
        }

        return ['phone', $this->phone($request)];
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
