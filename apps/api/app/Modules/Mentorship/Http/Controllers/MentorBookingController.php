<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MentorDayOff;
use App\Modules\Mentorship\Models\MentorProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The mentor's booking settings (L3, D-161): session length and days off. The weekly times stay in the M7.2
 * profile. Free times for mentees are calculated from all three.
 */
class MentorBookingController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->profile($request))]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'session_minutes' => ['required', 'integer', Rule::in([30, 45, 60])],
            'days_off' => ['present', 'array', 'max:'.MentorDayOff::MAX_AHEAD],
            'days_off.*' => ['date_format:Y-m-d', 'after_or_equal:today', 'before:'.now()->addYear()->toDateString(), 'distinct'],
        ]);
        $profile = $this->profile($request);
        DB::transaction(function () use ($profile, $data, $request) {
            $profile->forceFill(['session_minutes' => $data['session_minutes']])->save();
            $profile->daysOff()->delete();
            foreach ($data['days_off'] as $day) {
                MentorDayOff::create(['mentor_profile_id' => $profile->id, 'day' => $day]);
            }
            $this->audit->record('mentorship.profile.booking_settings', $request->user(), $profile, metadata: [
                'session_minutes' => $data['session_minutes'], 'days_off' => count($data['days_off']),
            ]);
        });

        return response()->json(['data' => $this->payload($profile->refresh())]);
    }

    private function profile(Request $request): MentorProfile
    {
        $profile = MentorProfile::where('user_id', $request->user()->id)->first();
        abort_if($profile === null, 404, 'Create your mentor profile first.');

        return $profile;
    }

    /** @return array<string, mixed> */
    private function payload(MentorProfile $profile): array
    {
        return [
            'session_minutes' => $profile->session_minutes,
            'days_off' => $profile->daysOff()->where('day', '>=', today())->pluck('day')->map(fn ($d) => $d->toDateString())->values(),
        ];
    }
}
