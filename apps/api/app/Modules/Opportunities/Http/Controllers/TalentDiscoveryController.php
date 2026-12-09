<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Opportunities\Models\OpportunityReport;
use App\Modules\Opportunities\Models\TalentInvitation;
use App\Modules\Opportunities\Models\TalentProfileView;
use App\Modules\Opportunities\Services\Moderation;
use App\Modules\Opportunities\Services\TalentDiscovery;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use App\Modules\Talent\Models\TalentEducation;
use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M3.7 (M3_PLAN §M3.7): employer talent discovery, consented profiles only.
 *  - members of a verified organisation search, open profiles (each opening recorded) and invite;
 *  - young people see their invitations (decline or report) and which organisations opened their profile.
 */
class TalentDiscoveryController extends Controller
{
    public function __construct(private readonly TalentDiscovery $discovery) {}

    public function search(Request $request, string $organisation): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'skill_id' => ['nullable', 'uuid'],
            'province_id' => ['nullable', 'uuid'],
            'availability' => ['nullable', Rule::in(TalentProfile::AVAILABILITY)],
            'education_level' => ['nullable', Rule::in(TalentEducation::LEVELS)],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $page = $this->discovery->search($request->user(), $organisation, $filters);

        return response()->json([
            'data' => collect($page->items())->map(fn (TalentProfile $p) => $this->discovery->card($p))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function open(Request $request, string $organisation, string $profile): JsonResponse
    {
        return response()->json(['data' => $this->discovery->open($request->user(), $organisation, $profile)]);
    }

    public function invite(Request $request, string $organisation, string $profile): JsonResponse
    {
        if (is_string($request->input('message'))) {
            $request->merge(['message' => SaveTalentProfileRequest::plainText($request->input('message'))]);
        }
        $data = $request->validate([
            'posting_id' => ['required', 'uuid'],
            'message' => ['nullable', 'string', 'max:'.TalentInvitation::MAX_MESSAGE],
        ]);
        $invitation = $this->discovery->invite($request->user(), $organisation, $profile, $data['posting_id'], $data['message'] ?? null);

        return response()->json(['data' => [
            'id' => $invitation->id,
            'status' => $invitation->status,
            'invitations_left_today' => $this->discovery->invitationsLeft($organisation),
            'invitation_allowance' => $this->discovery->invitationAllowance($organisation),
            'message' => 'Invitation sent. The person decides whether to apply; nothing more is shared unless they do.',
        ]], 201);
    }

    public function invitations(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->discovery->invitationsFor($request->user())->map(fn (TalentInvitation $i) => [
                'id' => $i->id,
                'status' => $i->status,
                'message' => $i->message,
                'created_at' => $i->created_at->toIso8601ZuluString(),
                'responded_at' => $i->responded_at?->toIso8601ZuluString(),
                'organisation' => ['id' => $i->organisation_id, 'name' => $i->organisation?->name],
                'posting' => $i->posting ? [
                    'id' => $i->posting->id,
                    'title' => $i->posting->title,
                    'type' => $i->posting->type,
                    'closes_at' => $i->posting->closes_at?->toIso8601ZuluString(),
                    'accepting_applications' => Moderation::acceptsApplications($i->posting),
                ] : null,
            ])->values()->all(),
        ]);
    }

    public function decline(Request $request, string $invitation): JsonResponse
    {
        $declined = $this->discovery->decline($request->user(), $invitation);

        return response()->json(['data' => ['id' => $declined->id, 'status' => $declined->status]]);
    }

    public function report(Request $request, string $invitation): JsonResponse
    {
        if (is_string($request->input('details'))) {
            $request->merge(['details' => SaveTalentProfileRequest::plainText($request->input('details'))]);
        }
        $data = $request->validate([
            'reason' => ['required', Rule::in(OpportunityReport::PERSON_REASONS)],
            'details' => ['nullable', 'string', 'max:1000', 'required_if:reason,other'],
        ], ['details.required_if' => 'Tell us what is wrong.']);
        $this->discovery->report($request->user(), $invitation, $data['reason'], $data['details'] ?? null);

        return response()->json(['data' => ['message' => 'Thank you. The YTP team will look at your report. The organisation is not told who reported it.']], 201);
    }

    public function views(Request $request): JsonResponse
    {
        $filters = $request->validate(['page' => ['nullable', 'integer', 'min:1']]);
        $page = $this->discovery->viewsFor($request->user(), (int) ($filters['page'] ?? 1));

        return response()->json([
            'data' => collect($page->items())->map(fn (TalentProfileView $v) => [
                'id' => $v->id,
                // The organisation's name only: the member who opened the profile is never shown.
                'organisation' => $v->organisation?->name,
                'viewed_at' => $v->created_at->toIso8601ZuluString(),
            ])->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
