<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** A real hash to check against when the phone is unknown, so both cases take the same time. */
    private const DUMMY_HASH = '$2y$12$9FRmvV8xDkZ.uqLZZ/1LCu8XriTM/mHglefDw0MD7OX9QLEKGNnxS';

    /** New account: phone, password and name. */
    public function register(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', Password::min(8)->max(100)],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        if (User::where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => __('rides.phone_taken')]);
        }

        $user = User::create([
            'phone' => $phone,
            'name' => $data['name'],
            'password' => $data['password'],
            'role' => UserRole::Passenger,
        ]);

        return $this->signedIn($user, $data['device_name'] ?? null, true)->setStatusCode(201);
    }

    public function login(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        $request->validate([
            'password' => ['required', 'string', 'max:100'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::where('phone', $phone)->first();
        $ok = Hash::check($request->string('password'), $user?->password ?? self::DUMMY_HASH);

        if (! $user || ! $user->password || ! $ok) {
            throw ValidationException::withMessages(['phone' => __('rides.login_failed')]);
        }
        if ($user->isBlocked()) {
            throw ValidationException::withMessages(['phone' => __('rides.account_blocked')]);
        }

        return $this->signedIn($user, $request->input('device_name'), false);
    }

    /** Change password; signs out every other device. */
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', Password::min(8)->max(100), 'different:current_password'],
        ]);
        $user = $request->user();

        if (! $user->password || ! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('rides.wrong_password')]);
        }

        $user->update(['password' => $data['password']]);
        $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();

        return response()->json(['message' => 'ok']);
    }

    private function signedIn(User $user, ?string $device, bool $isNew): JsonResponse
    {
        return response()->json([
            'token' => $user->createToken($device ?: 'mobile')->plainTextToken,
            'user' => new UserResource($user),
            'is_new' => $isNew,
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
