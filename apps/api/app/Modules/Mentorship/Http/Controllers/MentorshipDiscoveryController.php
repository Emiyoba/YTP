<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Services\Discovery;
use App\Modules\Mentorship\Services\ProfilePresenter;
use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Finding mentors and organisations (M7.4 §4.2, K6, D-156). Needs the adult declaration. */
class MentorshipDiscoveryController extends Controller
{
    public function __construct(private readonly Discovery $discovery, private readonly ProfilePresenter $present) {}

    public function mentors(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'topic' => ['nullable', 'uuid'], 'language' => ['nullable', 'uuid'], 'industry' => ['nullable', 'uuid'], 'skill' => ['nullable', 'uuid'],
            'experience' => ['nullable', Rule::in(MentorProfile::EXPERIENCE)],
            'organisation' => ['nullable', 'uuid'],
            'accepting' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $page = $this->discovery->searchMentors($request->user(), $filters);

        return response()->json([
            'data' => collect($page->items())->map(fn (MentorProfile $p) => $this->discovery->card($p))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'order' => 'newest_published'],
        ]);
    }

    public function mentor(Request $request, string $profile): JsonResponse
    {
        $found = $this->discovery->mentor($request->user(), $profile);
        $userId = $request->user()->id;

        return response()->json(['data' => $this->discovery->card($found) + [
            'your_request' => MentorshipRequest::waiting()->where('mentee_id', $userId)->where('mentor_id', $found->user_id)->value('id'),
            'your_mentor' => Mentorship::where('mentee_id', $userId)->where('mentor_id', $found->user_id)->whereIn('status', Mentorship::OPEN)->exists(),
        ]]);
    }

    public function organisations(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'mode' => ['nullable', Rule::in(['offers', 'supports'])],
            'topic' => ['nullable', 'uuid'], 'language' => ['nullable', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $page = $this->discovery->searchOrganisations($request->user(), $filters);

        return response()->json([
            'data' => collect($page->items())->map(fn (Organisation $o) => ['id' => $o->id, 'name' => $o->name, 'type' => $o->type, 'mode' => $o->mentorship_mode])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function organisation(Request $request, string $organisation): JsonResponse
    {
        [$org, $profile] = $this->discovery->organisation($request->user(), $organisation);

        return response()->json(['data' => ['id' => $org->id] + $this->present->organisation($org, $profile) + [
            'your_request' => MentorshipRequest::waiting()->where('mentee_id', $request->user()->id)->where('organisation_id', $org->id)->value('id'),
        ]]);
    }
}
