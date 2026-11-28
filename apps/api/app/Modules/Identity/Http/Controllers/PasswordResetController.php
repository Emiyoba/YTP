<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Http\Requests\PasswordResetRequest;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Always answers the same way, whether or not the email has an account,
     * so the endpoint cannot be used to discover registered addresses.
     */
    public function forgot(Request $request): JsonResponse
    {
        $email = mb_strtolower(trim((string) $request->input('email')));
        $request->merge(['email' => $email])->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        $status = Password::sendResetLink(['email' => $email]);

        if ($status === Password::RESET_LINK_SENT) {
            $user = User::where('email', $email)->first();
            $this->audit->record('auth.password_reset_requested', null, $user);
        }

        return response()->json([
            'message' => 'If an account exists for that email address, we have sent a link to reset the password.',
        ]);
    }

    public function reset(PasswordResetRequest $request): JsonResponse
    {
        $data = $request->validated();

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
                // Following the emailed link proves control of the inbox.
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            event(new PasswordReset($user));
            $this->audit->record('auth.password_reset', $user, $user);
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'This password reset link is invalid or has expired. Request a new one.',
            ]);
        }

        return response()->json(['message' => 'Your password has been reset. You can now log in.']);
    }
}
