<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Services\IdentityAccess;
use App\Modules\Talent\Moderation\Services\IdentityNoticeReleaser;
use App\Modules\Talent\Moderation\Services\ModerationAppeals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The owner's own appeals (M2_PLAN §1c; checkpoint 4.3 P3). Every query is
 * scoped to the signed-in user: another person's entry or appeal is 404.
 * Responses never include the restriction reason, internal notes or who
 * decided. A case reference is never accepted as an access key.
 */
class OwnerAppealController extends Controller
{
    public function __construct(
        private readonly ModerationAppeals $appeals,
        private readonly IdentityNoticeReleaser $releaser,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->releaser->releaseDue($request->user()->id); // read-time backstop for this owner
        // Captured after the backstop and BEFORE the list is read (D-079 as_of).
        $asOf = IdentityAccess::listAsOf();
        $rows = ModerationAppeal::where('user_id', $request->user()->id)->orderByDesc('created_at')->get();

        return response()->json([
            'data' => $rows->map(fn (ModerationAppeal $a) => ModerationAppeals::presentForOwner($a) + ['identity_notices' => IdentityAccess::noticesForOwner($a)])->values(),
            'daily_limit' => ModerationAppeals::DAILY_LIMIT,
            'unseen' => IdentityAccess::unseenCount($request->user()->id),
            'as_of' => $asOf->format('Y-m-d\TH:i:s\Z'),
        ]);
    }

    /** Unread notices for the Overview indicator (D-079). Read-only. */
    public function summary(Request $request): JsonResponse
    {
        $this->releaser->releaseDue($request->user()->id);

        return response()->json(['data' => ['unseen' => IdentityAccess::unseenCount($request->user()->id)]]);
    }

    /**
     * Mark the owner's own notices as seen (POST; idempotent). Requires the
     * `as_of` returned by GET me/moderation/appeals: only notices that existed
     * when that list was built are marked; later ones stay unread.
     */
    public function markSeen(Request $request): JsonResponse
    {
        $data = $request->validate(['as_of' => ['required', 'string', 'date_format:Y-m-d\TH:i:s\Z']]);
        $asOf = Carbon::createFromFormat('Y-m-d\TH:i:s\Z', $data['as_of'], 'UTC');
        if ($asOf === null || $asOf->greaterThan(now())) {
            throw ValidationException::withMessages(['as_of' => 'The list timestamp is not valid.']);
        }
        IdentityAccess::markSeen($request->user()->id, $asOf);

        return response()->json(['data' => ['unseen' => IdentityAccess::unseenCount($request->user()->id)]]);
    }

    public function appealSkill(Request $request, string $skill): JsonResponse
    {
        return $this->submit($request, TalentSkill::where('user_id', $request->user()->id)->whereKey($skill)->firstOrFail());
    }

    public function appealLanguage(Request $request, string $language): JsonResponse
    {
        return $this->submit($request, TalentLanguage::where('user_id', $request->user()->id)->whereKey($language)->firstOrFail());
    }

    public function withdraw(Request $request, string $appeal): JsonResponse
    {
        $model = ModerationAppeal::where('user_id', $request->user()->id)->whereKey($appeal)->firstOrFail();

        return response()->json(['data' => ModerationAppeals::presentForOwner($this->appeals->withdraw($request->user(), $model))]);
    }

    private function submit(Request $request, TalentSkill|TalentLanguage $entry): JsonResponse
    {
        $data = $request->validate(['message' => ['nullable', 'string', 'max:500']]);
        $message = isset($data['message']) ? SaveTalentProfileRequest::plainText($data['message']) : null;
        $appeal = $this->appeals->submit($request->user(), $entry, $message);

        return response()->json(['data' => ModerationAppeals::presentForOwner($appeal)], 201);
    }
}
