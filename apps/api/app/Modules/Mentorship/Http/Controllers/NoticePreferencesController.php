<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\MentorshipNoticePreference as Preference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Emails about mentorship" (M7.8a, M7_8_PLAN Q3, D-189): a person turns email on or off per group. Their
 * mentorship notification list keeps every notice whatever they choose; session reminders and safety notices
 * are always emailed.
 */
class NoticePreferencesController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->state($request->user())]);
    }

    public function update(Request $request): JsonResponse
    {
        $rules = [];
        foreach (Preference::GROUPS as $group) {
            $rules["email.{$group}"] = ['sometimes', 'boolean'];
        }
        $data = $request->validate(['email' => ['required', 'array']] + $rules);
        foreach (Preference::GROUPS as $group) {
            if (array_key_exists($group, $data['email'])) {
                Preference::updateOrCreate(['user_id' => $request->user()->id, 'notice_group' => $group], ['email' => (bool) $data['email'][$group]]);
            }
        }

        return response()->json(['data' => $this->state($request->user())]);
    }

    /** @return array<string, mixed> */
    private function state(User $user): array
    {
        $off = Preference::where('user_id', $user->id)->where('email', false)->pluck('notice_group')->all();

        return [
            'groups' => collect(Preference::GROUPS)->map(fn (string $g) => ['group' => $g, 'label' => Preference::LABELS[$g], 'email' => ! in_array($g, $off, true)])->values(),
            'always_emailed' => 'Session reminders, and notices that a mentorship, affiliation or programme place has ended, are always emailed.',
        ];
    }
}
