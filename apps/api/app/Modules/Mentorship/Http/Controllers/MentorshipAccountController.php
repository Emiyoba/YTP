<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Account settings M7 needs on every account: the time zone (H20) and the one-time adult declaration
 * (H17; no date of birth is stored, D-035).
 */
class MentorshipAccountController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function timeZone(Request $request): JsonResponse
    {
        return response()->json(['data' => ['time_zone' => $request->user()->time_zone, 'zones' => DateTimeZone::listIdentifiers()]]);
    }

    public function updateTimeZone(Request $request): JsonResponse
    {
        $data = $request->validate(['time_zone' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())]]);
        $user = $request->user();
        $before = $user->time_zone;
        if ($before !== $data['time_zone']) {
            $user->forceFill(['time_zone' => $data['time_zone']])->save();
            $this->audit->record('account.time_zone_changed', $user, $user, ['time_zone' => $before], ['time_zone' => $data['time_zone']]);
        }

        return response()->json(['data' => ['time_zone' => $user->time_zone]]);
    }

    public function declareAdult(Request $request): JsonResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Confirm that you are 18 or over to take part in mentorship.']);

        $declaredAt = DB::transaction(function () use ($request) {
            $user = $request->user()::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if ($user->mentorship_adult_declared_at === null) {
                $user->forceFill(['mentorship_adult_declared_at' => now()])->save();
                $this->audit->record('mentorship.adult_declared', $user, $user);
            }

            return $user->mentorship_adult_declared_at;
        });

        return response()->json(['data' => ['adult_declared' => true, 'declared_at' => $declaredAt->toIso8601ZuluString()]]);
    }
}
