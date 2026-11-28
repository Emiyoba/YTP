<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class EmailVerificationController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Confirms an email address from the signed link. Works without being
     * signed in (the link may be opened on another device): the signature,
     * expiry and email hash prove possession of the link.
     */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'uuid'],
            'hash' => ['required', 'string', 'size:40'],
            'expires' => ['required', 'integer'],
            'signature' => ['required', 'string', 'size:64'],
        ]);

        // Rebuild the exact URL that was signed (parameters are signed in key order).
        $params = ['expires' => $data['expires'], 'hash' => $data['hash'], 'id' => $data['id']];
        $signedUrl = route('api.v1.auth.verification.verify', $params + ['signature' => $data['signature']]);

        $user = User::find($data['id']);
        $valid = URL::hasValidSignature(Request::create($signedUrl))
            && $user
            && hash_equals(sha1($user->getEmailForVerification()), $data['hash']);

        if (! $valid) {
            throw ValidationException::withMessages([
                'link' => 'This confirmation link is invalid or has expired. Request a new one.',
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
            $this->audit->record('auth.email_verified', $user, $user);
        }

        return response()->json(['message' => 'Your email address is confirmed.', 'verified' => true]);
    }

    public function resend(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json(['message' => 'If your email address is not yet confirmed, a new link is on its way.']);
    }
}
