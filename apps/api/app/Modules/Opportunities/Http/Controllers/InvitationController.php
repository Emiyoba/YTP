<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Opportunities\Models\OrganisationInvitation;
use App\Modules\Opportunities\Services\Memberships;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Invitations addressed to the signed-in person's verified email address (M3.1). */
class InvitationController extends Controller
{
    public function __construct(private readonly Memberships $memberships) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $invitations = $user->email_verified_at === null ? collect() : OrganisationInvitation::with(['organisation', 'inviter'])
            ->where('email', mb_strtolower($user->email))->pending()->orderBy('created_at')->get();

        return response()->json([
            'data' => $invitations->map(fn (OrganisationInvitation $i) => [
                'id' => $i->id,
                'organisation' => ['id' => $i->organisation_id, 'name' => $i->organisation->name],
                'role' => $i->role,
                'invited_by' => $i->inviter?->full_name,
                'expires_at' => $i->expires_at->toIso8601ZuluString(),
            ])->values()->all(),
            'can_accept' => $user->hasPermission('workspace.employer.access'),
        ]);
    }

    public function accept(Request $request, string $invitation): JsonResponse
    {
        $member = $this->memberships->accept($request->user(), $invitation);

        return response()->json(['data' => ['organisation_id' => $member->organisation_id, 'role' => $member->role]], 201);
    }

    public function decline(Request $request, string $invitation): JsonResponse
    {
        $this->memberships->decline($request->user(), $invitation);

        return response()->json(null, 204);
    }
}
