<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Talent\Models\ConsentRecord;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\PrivacyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Privacy settings and consent history: the account owner's own only.
 * IAZ staff have no endpoint for consent records (D-044).
 */
class PrivacyController extends Controller
{
    public function __construct(private readonly PrivacyService $privacy) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->state($request->user()));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'visibility' => ['required', Rule::in([TalentProfile::PRIVATE, TalentProfile::DISCOVERABLE])],
            'consent' => ['nullable', 'array'],
            'consent.policy_version' => ['nullable', 'string', 'max:20'],
            'consent.agreed' => ['nullable', 'boolean'],
        ]);

        $consent = $data['consent'] ?? [];
        if (array_key_exists('agreed', $consent)) {
            $consent['agreed'] = (bool) $consent['agreed'];
        }

        $this->privacy->setVisibility($request->user(), $data['visibility'], $consent);

        return response()->json($this->state($request->user()));
    }

    public function consents(Request $request): JsonResponse
    {
        $records = ConsentRecord::where('user_id', $request->user()->id)
            ->orderByDesc('created_at')->orderByDesc('id')->get();

        return response()->json([
            'data' => $records->map(fn (ConsentRecord $r) => [
                'id' => $r->id,
                'purpose' => $r->purpose,
                'action' => $r->action,
                'policy_version' => $r->policy_version,
                'channel' => $r->channel,
                'created_at' => $r->created_at->toIso8601ZuluString(),
            ]),
        ]);
    }

    /** @return array<string, mixed> */
    private function state(User $user): array
    {
        $profile = TalentProfile::where('user_id', $user->id)->first();
        $consent = $this->privacy->currentConsent($user);
        $policy = PrivacyService::policy();

        return [
            'has_profile' => $profile !== null,
            'visibility' => $profile?->visibility ?? TalentProfile::PRIVATE,
            // Employer discovery is open (M3.7): a discoverable profile with the current consent can be found.
            'employer_discovery_active' => true,
            'findable' => $profile !== null && PrivacyService::findable()->whereKey($profile->id)->exists(),
            'consent' => [
                'purpose' => PrivacyService::PURPOSE,
                'granted' => $consent !== null,
                'granted_at' => $consent?->created_at->toIso8601ZuluString(),
                'policy_version' => $consent?->policy_version,
                'current_policy_accepted' => $consent?->policy_version === $policy['version'],
            ],
            'policy' => ['version' => $policy['version'], 'title' => $policy['title'], 'text' => $policy['text']],
        ];
    }
}
