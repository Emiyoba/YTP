<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Requests\RegisterRequest;
use App\Modules\Identity\Http\Resources\MeResource;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\RoleRequests;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Registration, login and logout for the web app (Sanctum SPA cookie session).
 */
class AuthController extends Controller
{
    private const MAX_FAILED_LOGINS = 5;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RoleRequests $roleRequests,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            // Granted now: self-registrable roles only (youth, client).
            $roles = Role::whereIn('slug', $data['account_types'] ?? [])->where('self_registrable', true)->get();
            $user->roles()->attach($roles->pluck('id'));
            $user->forceFill(['active_workspace' => $user->load('roles.permissions')->workspaces()->first()])->save();

            $requested = Role::whereIn('slug', $data['requested_roles'] ?? [])->where('requestable', true)->get();

            $this->audit->record('auth.registered', $user, $user, null, [
                'roles' => $roles->pluck('slug')->sort()->values()->all(),
                'requested_roles' => $requested->pluck('slug')->sort()->values()->all(),
            ]);

            // Applied for: pending requests only. No permission until IAZ approves.
            foreach ($requested as $role) {
                $this->roleRequests->submit($user, $role, via: 'registration');
            }

            return $user;
        });

        event(new Registered($user)); // queues the verification email

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return (new MeResource($user->fresh()))->response()->setStatusCode(201);
    }

    public function login(LoginRequest $request): MeResource
    {
        $credentials = $request->validated();

        // Brute-force protection: 5 failed attempts per email + IP per minute.
        $throttleKey = 'login-failures:'.$credentials['email'].'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_FAILED_LOGINS)) {
            $this->audit->record('auth.login_throttled', null, null, metadata: ['email' => $credentials['email']]);

            throw new ThrottleRequestsException(
                'Too many login attempts. Please try again in '.RateLimiter::availableIn($throttleKey).' seconds.',
                headers: ['Retry-After' => RateLimiter::availableIn($throttleKey)],
            );
        }

        $user = User::where('email', $credentials['email'])->first();

        // Always run a hash check so response time does not reveal whether the
        // email exists.
        $valid = Hash::check($credentials['password'], $user?->password ?? self::dummyHash());

        if (! $user || ! $valid) {
            RateLimiter::hit($throttleKey, 60);
            $this->audit->record('auth.login_failed', $user, $user, metadata: [
                'email' => $credentials['email'],
            ]);

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        if ($user->isSuspended()) {
            $this->audit->record('auth.login_blocked', $user, $user, metadata: ['reason' => 'suspended']);

            throw ValidationException::withMessages([
                'email' => 'This account is suspended. Contact the YTP team for help.',
            ]);
        }

        Auth::guard('web')->login($user, (bool) ($credentials['remember'] ?? false));
        $request->session()->regenerate(); // prevents session fixation

        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->record('auth.login', $user, $user);

        return new MeResource($user);
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($user) {
            $this->audit->record('auth.logout', $user, $user);
        }

        return response()->noContent();
    }

    private static function dummyHash(): string
    {
        static $hash;

        return $hash ??= Hash::make('ytp-timing-equaliser');
    }
}
