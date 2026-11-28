<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Http\Resources\MeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Self-service account management for the signed-in user.
 * Changing the email or password requires the current password.
 */
class AccountController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function updateProfile(Request $request): MeResource
    {
        /** @var User $user */
        $user = $request->user();
        $request->merge([
            'first_name' => trim((string) $request->input('first_name')),
            'last_name' => trim((string) $request->input('last_name')),
        ]);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
        ]);

        $before = $user->only(['first_name', 'last_name']);
        $user->fill($data);

        if ($user->isDirty()) {
            $after = $user->getDirty();
            $user->save();
            $this->audit->record('account.profile_updated', $user, $user, array_intersect_key($before, $after), $after);
        }

        return new MeResource($user);
    }

    public function updateEmail(Request $request): MeResource
    {
        /** @var User $user */
        $user = $request->user();
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['required', 'string', 'current_password:web'],
        ]);

        if ($data['email'] !== $user->email) {
            $old = $user->email;
            // The new address must be confirmed before workspaces open again.
            $user->forceFill(['email' => $data['email'], 'email_verified_at' => null])->save();
            $user->sendEmailVerificationNotification();
            $this->audit->record('account.email_changed', $user, $user, ['email' => $old], ['email' => $user->email]);
        }

        return new MeResource($user);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
        ]);

        // A new password hash signs out every other session (Sanctum
        // AuthenticateSession); this session is kept. The new remember token
        // invalidates "remember me" cookies on other devices.
        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        $this->audit->record('account.password_changed', $user, $user);

        return response()->json(['message' => 'Your password has been changed. Other devices have been signed out.']);
    }
}
