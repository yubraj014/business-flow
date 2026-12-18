<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        // Only this business's database is searched, so a user of another business is "unknown" here (TEN-06).
        $user = User::query()->where('email', $credentials['email'])->first();

        // Always do one hash check, so an unknown email takes as long as a wrong password (ACC-08).
        $passwordOk = Hash::check($credentials['password'], $user->password ?? Hash::make('timing-dummy'));

        if ($user === null || $user->password === null || ! $passwordOk || ! $user->canLogIn()) {
            // One message for every failure: never reveal whether the account exists (ACC-08).
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $user->createToken($credentials['device_name'] ?? 'web', ['*'], now()->addDays(7));

        return response()->json([
            'token' => $token->plainTextToken,
            'user' => $this->profile($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->profile($this->currentUser($request))]);
    }

    public function logout(Request $request): Response
    {
        $this->currentUser($request)->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function currentUser(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    /** @return array<string, mixed> */
    private function profile(User $user): array
    {
        return [
            'id' => $user->id,
            'email' => $user->email,
            'name' => $user->staff()->first()?->fullName(),
            'role' => $user->role()->value('name'),
            // ACC-19: the frontend uses this to show or hide things; the backend still checks every request
            'permissions' => $user->permissionKeys(),
        ];
    }

    public function acceptInvitation(Request $request): Response
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ]);

        $invitation = UserInvitation::query()
            ->where('token', hash('sha256', $data['token']))
            ->where('expires_at', '>', now()) // ACC-06: expired links are refused
            ->first();

        $user = $invitation?->user()->first();

        if ($invitation === null || $user === null || ! $user->canLogIn()) {
            throw ValidationException::withMessages(['token' => 'This invitation link is invalid or has expired.']);
        }

        DB::connection('tenant')->transaction(function () use ($user, $invitation, $data) {
            $user->forceFill(['password' => $data['password'], 'email_verified_at' => now()])->save();
            $invitation->delete(); // a link works once
        });

        return response()->noContent();
    }
}
