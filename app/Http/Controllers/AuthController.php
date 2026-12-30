<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RecordApp;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $request->merge([
            'email' => Str::lower((string) $request->input('email')),
            'username' => Str::lower(trim((string) $request->input('username'))),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'min:3', 'max:20', 'alpha_dash:ascii', 'not_regex:/^demo/', Rule::unique('users', 'username')->withoutTrashed()],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(8)],
            'device_name' => ['required', 'string', 'max:255'],
        ], ['username.not_regex' => 'Usernames starting with "demo" are reserved.']);

        $user = User::create($data);
        $user->acceptInvitations();

        return $this->tokenResponse($user, $data['device_name'], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $user = User::where('email', Str::lower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        // Only after the password matches, so the ban isn't revealed to someone guessing.
        if ($user->isBanned()) {
            throw ValidationException::withMessages(['email' => 'This account has been banned.']);
        }

        return $this->tokenResponse($user, $data['device_name']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => new UserResource($request->user())]);
    }

    /**
     * Delete your account (App Store requirement). Games you finished stay in your opponents'
     * history without you; games in progress end as a resignation; waiting invites go.
     */
    public function destroy(Request $request): Response
    {
        $user = $request->user();
        abort_if($user->is_demo, 403, "Demo accounts can't be deleted.");

        $request->validate(['password' => ['required', 'string']]);
        if (! Hash::check($request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['password' => 'That password is incorrect.']);
        }

        DB::transaction(fn () => $user->deleteAccount());

        return response()->noContent();
    }

    /**
     * Sign out: this device's token stops working.
     */
    public function signOut(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }

    private function tokenResponse(User $user, string $deviceName, int $status = 200): JsonResponse
    {
        RecordApp::record($user, request()->header('X-Etoile-App'));

        return response()->json([
            'token' => $user->createToken($deviceName)->plainTextToken,
            'user' => new UserResource($user),
        ], $status);
    }
}
