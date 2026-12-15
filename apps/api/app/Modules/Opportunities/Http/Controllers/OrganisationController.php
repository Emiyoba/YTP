<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Opportunities\Http\Requests\SaveOrganisationRequest;
use App\Modules\Opportunities\Http\Resources\OrganisationResource;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationInvitation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Services\Memberships;
use App\Modules\Opportunities\Services\Organisations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Employer workspace's organisations (M3.1, D-102). Members see their organisations; owners manage
 * the profile, logo and members. Non-members get 404.
 */
class OrganisationController extends Controller
{
    public function __construct(
        private readonly Organisations $organisations,
        private readonly Memberships $memberships,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $memberships = OrganisationMember::with(['organisation.industry', 'organisation.province', 'organisation.logo'])
            ->where('user_id', $request->user()->id)->orderBy('joined_at')->orderBy('id')->get();

        return response()->json([
            'data' => $memberships->map(fn (OrganisationMember $m) => (new OrganisationResource($m->organisation))->withRole($m->role)->resolve($request))->all(),
            'limit' => Organisation::MAX_PER_USER,
        ]);
    }

    public function store(SaveOrganisationRequest $request): JsonResponse
    {
        $organisation = $this->organisations->create($request->user(), $request->validated());

        return response()->json(['data' => $this->present($request, $organisation, OrganisationMember::OWNER)], 201);
    }

    public function show(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->membership($request->user(), $organisation);

        return response()->json(['data' => $this->present($request, $member->organisation, $member->role)]);
    }

    public function update(SaveOrganisationRequest $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->ownership($request->user(), $organisation);
        $updated = $this->organisations->update($request->user(), $member->organisation, $request->validated());

        return response()->json(['data' => $this->present($request, $updated, $member->role)]);
    }

    public function destroy(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->ownership($request->user(), $organisation);
        $request->validate(['confirm_name' => ['required', 'string']]);
        if (trim((string) $request->input('confirm_name')) !== $member->organisation->name) {
            throw ValidationException::withMessages(['confirm_name' => 'Type the organisation name exactly to confirm.']);
        }
        $this->organisations->delete($request->user(), $member->organisation);

        return response()->json(null, 204);
    }

    public function uploadLogo(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->ownership($request->user(), $organisation);
        $request->validate(['file' => ['required', 'file', 'max:2048']], ['file.max' => 'The logo must be 2 MB or smaller.']);
        $updated = $this->organisations->setLogo($request->user(), $member->organisation, $request->file('file'));

        return response()->json(['data' => $this->present($request, $updated, $member->role)], 202);
    }

    public function removeLogo(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->ownership($request->user(), $organisation);
        $this->organisations->removeLogo($request->user(), $member->organisation);

        return response()->json(['data' => $this->present($request, $member->organisation->fresh(), $member->role)]);
    }

    /** Public: a clean organisation logo, served as an image only. */
    public function logo(string $organisation): StreamedResponse
    {
        $logo = $this->organisations->logoFile($organisation);
        abort_if($logo === null, 404);
        $stream = Storage::disk(config('documents.disk'))->readStream((string) $logo->storage_key);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $logo->mime_type,
            'Content-Length' => (string) $logo->size_bytes,
            'Content-Disposition' => 'inline; filename="logo.'.$logo->extension.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Cache-Control' => 'public, max-age=300',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
    }

    public function members(Request $request, string $organisation): JsonResponse
    {
        $me = $this->organisations->membership($request->user(), $organisation);
        $members = OrganisationMember::with('user')->where('organisation_id', $organisation)->orderBy('joined_at')->orderBy('id')->get();

        return response()->json([
            'data' => $members->map(fn (OrganisationMember $m) => [
                'id' => $m->id,
                'name' => $m->user->full_name,
                'email' => $m->user->email,
                'role' => $m->role,
                'joined_at' => $m->joined_at->toIso8601ZuluString(),
                'is_me' => $m->user_id === $request->user()->id,
            ])->all(),
            // Open invitations are shown to owners only.
            'invitations' => $me->isOwner()
                ? OrganisationInvitation::with('inviter')->where('organisation_id', $organisation)->pending()->orderBy('created_at')->get()
                    ->map(fn (OrganisationInvitation $i) => [
                        'id' => $i->id, 'email' => $i->email, 'role' => $i->role,
                        'invited_by' => $i->inviter?->full_name, 'expires_at' => $i->expires_at->toIso8601ZuluString(),
                    ])->all()
                : [],
            'limit' => Organisation::MAX_MEMBERS,
        ]);
    }

    public function invite(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->ownership($request->user(), $organisation);
        $data = $request->validate([
            'email' => ['required', 'string', 'max:254', 'email:rfc'],
            'role' => ['required', Rule::in(OrganisationMember::ROLES)],
        ]);
        $invitation = $this->memberships->invite($request->user(), $member->organisation, $data['email'], $data['role']);

        return response()->json(['data' => ['id' => $invitation->id, 'email' => $invitation->email, 'role' => $invitation->role,
            'invited_by' => $request->user()->full_name, 'expires_at' => $invitation->expires_at->toIso8601ZuluString()]], 201);
    }

    public function revokeInvitation(Request $request, string $organisation, string $invitation): JsonResponse
    {
        $member = $this->organisations->ownership($request->user(), $organisation);
        $this->memberships->revoke($request->user(), $member->organisation, $invitation);

        return response()->json(null, 204);
    }

    public function changeRole(Request $request, string $organisation, string $member): JsonResponse
    {
        $owner = $this->organisations->ownership($request->user(), $organisation);
        $data = $request->validate(['role' => ['required', Rule::in(OrganisationMember::ROLES)]]);
        $updated = $this->memberships->changeRole($request->user(), $owner->organisation, $member, $data['role']);

        return response()->json(['data' => ['id' => $updated->id, 'role' => $updated->role]]);
    }

    /** Owners remove anyone; any member can remove themselves (leave). */
    public function removeMember(Request $request, string $organisation, string $member): JsonResponse
    {
        $me = $this->organisations->membership($request->user(), $organisation);
        abort_unless($me->isOwner() || $me->id === $member, 403, 'Only an owner of this organisation can remove other members.');
        $this->memberships->remove($request->user(), $me->organisation, $member);

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function present(Request $request, Organisation $organisation, string $role): array
    {
        return (new OrganisationResource($organisation->load(['industry', 'province', 'logo'])))->withRole($role)->resolve($request);
    }
}
