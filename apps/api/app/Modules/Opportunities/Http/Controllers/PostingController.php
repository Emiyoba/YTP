<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Opportunities\Http\Requests\SavePostingRequest;
use App\Modules\Opportunities\Http\Resources\PostingResource;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Services\Organisations;
use App\Modules\Opportunities\Services\Postings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * An organisation's postings in the Employer workspace (M3.3, D-105). Every member sees them; owners
 * manage all, recruiters the ones they created. Non-members get 404.
 */
class PostingController extends Controller
{
    public function __construct(
        private readonly Organisations $organisations,
        private readonly Postings $postings,
    ) {}

    public function index(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->membership($request->user(), $organisation);
        $filters = $request->validate(['status' => ['nullable', Rule::in(Posting::STATUSES)]]);
        $rows = Posting::with('creator')->where('organisation_id', $organisation)
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("CASE status WHEN 'published' THEN 0 WHEN 'draft' THEN 1 WHEN 'closed' THEN 2 ELSE 3 END")
            ->orderByDesc('updated_at')->limit(200)->get();

        return response()->json([
            'data' => $rows->map(fn (Posting $p) => (new PostingResource($p))->withAccess($this->postings->canManage($member, $p), true)->resolve($request))->all(),
            'can_publish' => $member->organisation->isVerified(),
            'limit' => Posting::MAX_OPEN_PER_ORGANISATION,
        ]);
    }

    public function store(SavePostingRequest $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->membership($request->user(), $organisation);
        $posting = $this->postings->create($request->user(), $member->organisation, $request->modelData());

        return response()->json(['data' => $this->present($request, $member, $posting)], 201);
    }

    public function show(Request $request, string $organisation, string $posting): JsonResponse
    {
        [$member, $model] = $this->postings->find($request->user(), $organisation, $posting);

        return response()->json(['data' => $this->present($request, $member, $model), 'can_publish' => $member->organisation->isVerified()]);
    }

    public function update(SavePostingRequest $request, string $organisation, string $posting): JsonResponse
    {
        [$member, $model] = $this->postings->find($request->user(), $organisation, $posting);
        $this->postings->assertCanManage($member, $model);
        $updated = $this->postings->update($request->user(), $model, $request->modelData());

        return response()->json(['data' => $this->present($request, $member, $updated)]);
    }

    public function destroy(Request $request, string $organisation, string $posting): JsonResponse
    {
        [$member, $model] = $this->postings->find($request->user(), $organisation, $posting);
        $this->postings->assertCanManage($member, $model);
        $this->postings->delete($request->user(), $model);

        return response()->json(null, 204);
    }

    public function publish(Request $request, string $organisation, string $posting): JsonResponse
    {
        [$member, $model] = $this->postings->find($request->user(), $organisation, $posting);
        $this->postings->assertCanManage($member, $model);
        $request->validate(['confirm_no_fees' => ['accepted']], [
            'confirm_no_fees.accepted' => 'Confirm that applicants are never asked to pay anything to apply or to be selected.',
        ]);

        return response()->json(['data' => $this->present($request, $member, $this->postings->publish($request->user(), $model))]);
    }

    public function close(Request $request, string $organisation, string $posting): JsonResponse
    {
        [$member, $model] = $this->postings->find($request->user(), $organisation, $posting);
        $this->postings->assertCanManage($member, $model);

        return response()->json(['data' => $this->present($request, $member, $this->postings->close($request->user(), $model))]);
    }

    /** M3.9.2: a new draft from this posting (any member who may manage it). */
    public function copy(Request $request, string $organisation, string $posting): JsonResponse
    {
        [$member, $model] = $this->postings->find($request->user(), $organisation, $posting);
        $this->postings->assertCanManage($member, $model);
        $copy = $this->postings->copy($request->user(), $model);

        return response()->json(['data' => $this->present($request, $member, $copy)], 201);
    }

    /** M3.9.2: a later closing date for an open posting (recorded as a terms change). */
    public function extend(Request $request, string $organisation, string $posting): JsonResponse
    {
        [$member, $model] = $this->postings->find($request->user(), $organisation, $posting);
        $this->postings->assertCanManage($member, $model);
        $closesAt = $this->closingDate($request);
        if (! $model->isOpen()) {
            abort(409, 'Only an open posting can be extended. A posting closed early can be reopened.');
        }
        if ($closesAt->lessThanOrEqualTo($model->closes_at)) {
            throw ValidationException::withMessages(['closing_date' => 'Choose a date later than the current closing date.']);
        }

        return response()->json(['data' => $this->present($request, $member, $this->postings->update($request->user(), $model, ['closes_at' => $closesAt]))]);
    }

    /** M3.9.2 (J5): reopens a posting closed early, once, within 30 days. */
    public function reopen(Request $request, string $organisation, string $posting): JsonResponse
    {
        [$member, $model] = $this->postings->find($request->user(), $organisation, $posting);
        $this->postings->assertCanManage($member, $model);

        return response()->json(['data' => $this->present($request, $member, $this->postings->reopen($request->user(), $model, $this->closingDate($request)))]);
    }

    private function closingDate(Request $request): Carbon
    {
        $data = $request->validate(['closing_date' => ['required', 'date_format:Y-m-d']]);

        return Carbon::parse($data['closing_date'], SavePostingRequest::TIMEZONE)->endOfDay()->utc();
    }

    public function archive(Request $request, string $organisation, string $posting): JsonResponse
    {
        [$member, $model] = $this->postings->find($request->user(), $organisation, $posting);
        $this->postings->assertCanManage($member, $model);

        return response()->json(['data' => $this->present($request, $member, $this->postings->archive($request->user(), $model))]);
    }

    /** @return array<string, mixed> */
    private function present(Request $request, OrganisationMember $member, Posting $posting): array
    {
        $posting->load(['creator', 'province', 'skills.skill', 'revisions']);

        return (new PostingResource($posting))->withAccess($this->postings->canManage($member, $posting))->resolve($request);
    }
}
