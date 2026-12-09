<?php

namespace App\Modules\Entitlements\Services;

use App\Modules\Entitlements\Models\EntitlementGrant;

/**
 * Before a grant ends (M5a §1, D-139): the holder is told 14 days before (or at once, for a grant with
 * less left) and on the day it ends, naming the value they go back to. A grant followed by a new
 * approved grant that starts by its end date sends nothing. Each notice carries a key, so running the
 * round again sends nothing more.
 */
class EndingNotices
{
    public const DAYS_BEFORE = 14;

    public function __construct(private readonly EntitlementNotifier $notifier) {}

    /** @return array{soon: int, today: int} */
    public function dailyRound(): array
    {
        $counts = ['soon' => 0, 'today' => 0];
        $endOfToday = now('Africa/Lusaka')->endOfDay()->utc();
        $grants = EntitlementGrant::with(['definition', 'agreement'])->where('status', EntitlementGrant::APPROVED)
            ->whereNull('revoked_at')->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())->where('ends_at', '<=', now()->addDays(self::DAYS_BEFORE))->get();
        foreach ($grants as $grant) {
            if ($this->followedOn($grant)) {
                continue;
            }
            // "Ends today" when its last day (the day before ends_at, at midnight Lusaka) is today.
            $today = $grant->ends_at->copy()->subSecond()->lte($endOfToday);
            $counts[$today ? 'today' : 'soon'] += $this->notifier->grantEnding($grant, $today);
        }

        return $counts;
    }

    /** Another approved grant for the same holder and feature starts by this one's end and runs past it. */
    private function followedOn(EntitlementGrant $grant): bool
    {
        return EntitlementGrant::whereKeyNot($grant->id)->where('feature', $grant->feature)
            ->where($grant->organisation_id !== null ? 'organisation_id' : 'user_id', $grant->organisation_id ?? $grant->user_id)
            ->where('status', EntitlementGrant::APPROVED)->whereNull('revoked_at')
            ->where('starts_at', '<=', $grant->ends_at)->where('ends_at', '>', $grant->ends_at)->exists();
    }
}
