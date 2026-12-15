<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Services\LearningKeys;
use App\Modules\Learning\Services\Providers;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * An organisation's learning (M8.2 §11.1): its provider request and status, and the members' learning keys.
 * Members only (404 otherwise); owners and learning managers act.
 */
class OrganisationLearningController extends Controller
{
    public function __construct(private readonly Providers $providers, private readonly LearningKeys $keys) {}

    public function show(Request $request, string $organisation): JsonResponse
    {
        $member = $this->keys->member($request->user(), $organisation);
        $org = $member->organisation;
        $provider = $this->providers->organisationRecord($org->id);

        return response()->json(['data' => [
            'organisation' => ['id' => $org->id, 'name' => $org->name, 'verified' => $org->isVerified(), 'suspended' => $org->isSuspended()],
            'blocked_reason' => $this->providers->blockedReason($org),
            'provider' => $provider === null ? null : LearningPresenter::provider($provider),
            'your_keys' => $this->keys->keysOf($member),
            'you_are_owner' => $member->isOwner(),
            'you_can_manage' => $this->keys->canManage($member),
        ]]);
    }

    public function request(Request $request, string $organisation): JsonResponse
    {
        $member = $this->keys->member($request->user(), $organisation);
        $this->providers->request($member, TrainerProviderController::details($request, true));

        return $this->show($request, $organisation);
    }

    public function update(Request $request, string $organisation): JsonResponse
    {
        $member = $this->keys->member($request->user(), $organisation);
        $this->providers->updateOrganisation($member, TrainerProviderController::details($request, false));

        return $this->show($request, $organisation);
    }

    public function withdraw(Request $request, string $organisation): JsonResponse
    {
        $this->providers->withdrawOrganisation($this->keys->member($request->user(), $organisation));

        return $this->show($request, $organisation);
    }

    public function keys(Request $request, string $organisation): JsonResponse
    {
        $this->keys->member($request->user(), $organisation);
        $members = OrganisationMember::with('user:id,first_name,last_name,email')->where('organisation_id', $organisation)->orderBy('joined_at')->orderBy('id')->get();

        return response()->json(['data' => $members->map(fn (OrganisationMember $m) => [
            'member_id' => $m->id, 'name' => $m->user->full_name, 'email' => $m->user->email, 'role' => $m->role, 'keys' => $this->keys->keysOf($m),
        ])->values(), 'keys' => collect(LearningKeys::KEYS)->map(fn ($k) => ['key' => $k, 'label' => LearningKeys::label($k)])->values()]);
    }

    public function setKeys(Request $request, string $organisation, string $member): JsonResponse
    {
        $data = $request->validate(['keys' => ['present', 'array'], 'keys.*' => [Rule::in(LearningKeys::KEYS)]]);
        $keys = $this->keys->setKeys($this->keys->member($request->user(), $organisation), $member, $data['keys']);

        return response()->json(['data' => ['member_id' => $member, 'keys' => $keys]]);
    }
}
