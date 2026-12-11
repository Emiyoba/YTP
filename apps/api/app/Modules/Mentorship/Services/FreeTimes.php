<?php

namespace App\Modules\Mentorship\Services;

use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipSession as Session;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Bookable free times (L3, D-161), calculated from the mentor's weekly availability (M7.2) in the mentor's
 * own time zone, minus days off and any upcoming session of the mentor or the mentee. Times run from 24
 * hours to 28 days ahead, in steps of the mentor's session length. Results are UTC; screens show them in
 * each viewer's zone (H20). Daylight saving is handled by building each day's times in the mentor's zone.
 */
class FreeTimes
{
    /** @return list<array{starts_at: CarbonImmutable, ends_at: CarbonImmutable}> */
    public function for(Mentorship $mentorship, ?string $ignoreSessionId = null): array
    {
        $profile = MentorProfile::with(['availability', 'daysOff', 'user:id,time_zone'])->where('user_id', $mentorship->mentor_id)->first();
        if ($profile === null || $profile->availability->isEmpty()) {
            return [];
        }
        $zone = $profile->user->time_zone ?: 'Africa/Lusaka';
        $minutes = $profile->session_minutes ?: 60;
        $from = CarbonImmutable::now('UTC')->addHours(Session::MIN_HOURS_AHEAD);
        $until = CarbonImmutable::now('UTC')->addDays(Session::BOOKING_DAYS_AHEAD);
        $daysOff = $profile->daysOff->map(fn ($d) => $d->day->format('Y-m-d'))->all();
        $busy = $this->busy([$mentorship->mentor_id, $mentorship->mentee_id], $ignoreSessionId);

        $free = [];
        for ($day = $from->setTimezone($zone)->startOfDay(); $day->lte($until->setTimezone($zone)); $day = $day->addDay()) {
            if (in_array($day->format('Y-m-d'), $daysOff, true)) {
                continue;
            }
            foreach ($profile->availability->where('weekday', $day->dayOfWeekIso) as $rule) {
                $start = CarbonImmutable::parse($day->format('Y-m-d').' '.substr((string) $rule->starts_at, 0, 5), $zone);
                $end = CarbonImmutable::parse($day->format('Y-m-d').' '.substr((string) $rule->ends_at, 0, 5), $zone);
                for ($slot = $start; $slot->addMinutes($minutes)->lte($end); $slot = $slot->addMinutes($minutes)) {
                    $utcStart = $slot->setTimezone('UTC');
                    $utcEnd = $utcStart->addMinutes($minutes);
                    if ($utcStart->lt($from) || $utcStart->gt($until) || $this->overlaps($busy, $utcStart, $utcEnd)) {
                        continue;
                    }
                    $free[$utcStart->getTimestamp()] = ['starts_at' => $utcStart, 'ends_at' => $utcEnd];
                }
            }
        }
        ksort($free);

        return array_values($free);
    }

    /** The free time starting exactly then, if there is one. @return ?array{starts_at: CarbonImmutable, ends_at: CarbonImmutable} */
    public function find(Mentorship $mentorship, CarbonImmutable $startsAt): ?array
    {
        foreach ($this->for($mentorship) as $time) {
            if ($time['starts_at']->equalTo($startsAt)) {
                return $time;
            }
        }

        return null;
    }

    /** Whether any of these people has an upcoming session (or a proposed new time) overlapping the period. @param list<?string> $userIds */
    public function clash(array $userIds, CarbonImmutable $start, CarbonImmutable $end, ?string $ignoreSessionId = null, bool $fixedOnly = false): bool
    {
        return $this->overlaps($this->busy($userIds, $ignoreSessionId, $fixedOnly), $start, $end);
    }

    /** @param list<?string> $userIds @return Collection<int, array{0: CarbonImmutable, 1: CarbonImmutable}> */
    private function busy(array $userIds, ?string $ignoreSessionId, bool $fixedOnly = false): Collection
    {
        $sessionIds = MentorshipSessionParticipant::whereIn('user_id', array_filter($userIds))->whereIn('response', ['invited', 'accepted'])->select('session_id');
        $sessions = Session::whereIn('id', $sessionIds)->whereIn('status', $fixedOnly ? Session::FIXED : Session::UPCOMING)->where('ends_at', '>', now())
            ->when($ignoreSessionId, fn ($q) => $q->whereKeyNot($ignoreSessionId))->get();

        return $sessions->flatMap(function (Session $s) {
            $periods = [[CarbonImmutable::instance($s->starts_at), CarbonImmutable::instance($s->ends_at)]];
            if ($s->reschedule_starts_at !== null) {
                $start = CarbonImmutable::instance($s->reschedule_starts_at);
                $periods[] = [$start, $start->addMinutes((int) $s->reschedule_duration)];
            }

            return $periods;
        });
    }

    /** @param Collection<int, array{0: CarbonImmutable, 1: CarbonImmutable}> $busy */
    private function overlaps(Collection $busy, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return $busy->contains(fn (array $p) => $p[0]->lt($end) && $p[1]->gt($start));
    }
}
