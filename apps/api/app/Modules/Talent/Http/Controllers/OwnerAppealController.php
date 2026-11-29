<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Services\ModerationAppeals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The owner's own appeals (M2_PLAN §1c; checkpoint 4.3 P3). Every query is
 * scoped to the signed-in user: another person's entry or appeal is 404.
 * Responses never include the restriction reason, internal notes or who
 * decided. A case reference is never accepted as an access key.
 */
class OwnerAppealController extends Controller
{
    public function __construct(private readonly ModerationAppeals $appeals) {}

    public function index(Request $request): JsonResponse
    {
        $rows = ModerationAppeal::where('user_id', $request->user()->id)->orderByDesc('created_at')->get();

        return response()->json([
            'data' => $rows->map(fn (ModerationAppeal $a) => ModerationAppeals::presentForOwner($a))->values(),
            'daily_limit' => ModerationAppeals::DAILY_LIMIT,
        ]);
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
