<?php

namespace App\Modules\Entitlements\Services;

use App\Models\User;
use App\Modules\Entitlements\Models\EntitlementDefinition;
use App\Modules\Entitlements\Models\EntitlementGrant;
use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The one place every module asks "may this person or organisation use this feature, and how much?"
 * (M5a, M5A_PLAN §1, D-139). The answer is the best of the feature's free default and every current
 * grant (approved, started, not ended, not revoked). Organisation grants count only for that
 * organisation and not while it is suspended; a person's grants never reach an organisation and the
 * reverse. Read from the database on each call (no cache in M5a). Other modules never read grants
 * themselves (a test checks this).
 *
 * Each feature counts its own use from its own records and passes it in (M5a §5 change 2).
 */
class Entitlements
{
    /** How long after a grant ends a refusal still names it (M5a §1). */
    public const RECENTLY_ENDED_DAYS = 30;

    public function definition(string $code): EntitlementDefinition
    {
        return EntitlementDefinition::findOrFail($code);
    }

    /** @return Collection<int, EntitlementDefinition> */
    public function catalogue(): Collection
    {
        return EntitlementDefinition::orderBy('subject')->orderBy('code')->get();
    }

    /** The value that applies now: a limit, or 1 / 0 for a feature that is on or off. */
    public function limit(Organisation|User $holder, string $code): int
    {
        $definition = $this->definitionFor($holder, $code);
        $best = $this->currentGrant($holder, $definition);

        return max($definition->free_value, $best?->value ?? 0);
    }

    public function can(Organisation|User $holder, string $code): bool
    {
        return $this->limit($holder, $code) > 0;
    }

    /** What is left of a limit, given the use the feature counted since windowStart(). */
    public function remaining(Organisation|User $holder, string $code, int $used): int
    {
        return max(0, $this->limit($holder, $code) - $used);
    }

    /** The start of the period a limit counts over: the last 24 hours, today or this month (Lusaka). */
    public function windowStart(string $code, ?Carbon $at = null): Carbon
    {
        $at = ($at ?? now())->copy();

        return match ($this->definition($code)->period) {
            EntitlementDefinition::ROLLING_24H => $at->subDay(),
            EntitlementDefinition::DAY => $at->setTimezone('Africa/Lusaka')->startOfDay()->utc(),
            EntitlementDefinition::MONTH => $at->setTimezone('Africa/Lusaka')->startOfMonth()->utc(),
            default => throw new LogicException("{$code} is not a limit."),
        };
    }

    /**
     * Why the value is what it is: the free default, the grant that decides (if any) and until when,
     * and a grant that ended in the last 30 days when none applies now (for the refusal message).
     *
     * @return array{feature: string, name: string, value: int, free_value: int, period: ?string, unit: ?string, suspended: bool, grant: ?array<string, mixed>, ended_recently: ?array<string, mixed>}
     */
    public function explain(Organisation|User $holder, string $code): array
    {
        $definition = $this->definitionFor($holder, $code);
        $grant = $this->currentGrant($holder, $definition);
        $suspended = $holder instanceof Organisation && $holder->isSuspended();
        $deciding = $grant !== null && $grant->value > $definition->free_value ? $grant : null;

        return [
            'feature' => $definition->code,
            'name' => $definition->name,
            'value' => max($definition->free_value, $grant?->value ?? 0),
            'free_value' => $definition->free_value,
            'period' => $definition->period,
            'unit' => $definition->unit,
            'suspended' => $suspended,
            'grant' => $deciding === null ? null : self::grantSummary($deciding),
            'ended_recently' => $deciding !== null || $suspended ? null : $this->recentlyEnded($holder, $definition),
        ];
    }

    /**
     * Grants the holder has now (and, for its own page, ones not yet started), newest first.
     *
     * @return Collection<int, EntitlementGrant>
     */
    public function holdings(Organisation|User $holder): Collection
    {
        return $this->grantsOf($holder)->where('status', EntitlementGrant::APPROVED)->whereNull('revoked_at')
            ->where('ends_at', '>', now())->with(['definition', 'agreement'])->orderBy('ends_at')->get();
    }

    /**
     * For a person's data download: grants they hold or held, and requests for more they made for an
     * organisation. Staff who decided are never named.
     *
     * @return array{entitlement_grants: list<array<string, mixed>>, allowance_requests: list<array<string, mixed>>}
     */
    public function forDataDownload(User $user): array
    {
        $at = fn ($v) => $v === null ? null : Carbon::parse($v)->toIso8601ZuluString();

        return [
            'entitlement_grants' => EntitlementGrant::with('definition')->where('user_id', $user->id)->where('status', EntitlementGrant::APPROVED)
                ->orderBy('starts_at')->get()->map(fn (EntitlementGrant $g) => [
                    'feature' => $g->definition->name, 'source' => $g->source, 'value' => $g->value,
                    'starts_at' => $at($g->starts_at), 'ends_at' => $at($g->ends_at), 'revoked_at' => $at($g->revoked_at),
                ])->all(),
            'allowance_requests' => DB::table('entitlement_requests as r')->join('organisations as o', 'o.id', '=', 'r.organisation_id')
                ->join('entitlement_definitions as d', 'd.code', '=', 'r.feature')->where('r.asked_by', $user->id)->orderBy('r.created_at')
                ->get(['o.name as organisation', 'd.name as feature', 'r.reason', 'r.value_asked', 'r.status', 'r.created_at'])
                ->map(fn ($r) => [
                    'organisation' => $r->organisation, 'feature' => $r->feature, 'reason' => $r->reason,
                    'value_asked' => $r->value_asked, 'status' => $r->status, 'created_at' => $at($r->created_at),
                ])->all(),
        ];
    }

    /** Records that a limit refused an organisation: at most one row an hour (for the report, §1.3). */
    public function refused(Organisation $organisation, string $code, int $limit): void
    {
        DB::table('entitlement_refusals')->insertOrIgnore([
            'feature' => $code, 'organisation_id' => $organisation->id, 'limit_value' => $limit,
            'hour' => now()->startOfHour(), 'created_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    public static function grantSummary(EntitlementGrant $grant): array
    {
        $grant->loadMissing('agreement');

        return [
            'id' => $grant->id,
            'source' => $grant->source,
            'value' => $grant->value,
            'starts_at' => $grant->starts_at->toIso8601ZuluString(),
            'ends_at' => $grant->ends_at->toIso8601ZuluString(),
            'agreement' => $grant->agreement === null ? null : [
                'reference' => $grant->agreement->reference, 'partner_name' => $grant->agreement->partner_name,
            ],
        ];
    }

    private function definitionFor(Organisation|User $holder, string $code): EntitlementDefinition
    {
        $definition = $this->definition($code);
        $expected = $holder instanceof Organisation ? EntitlementDefinition::ORGANISATION : EntitlementDefinition::PERSON;
        if ($definition->subject !== $expected) {
            throw new LogicException("{$code} is held by {$definition->subject}s, not {$expected}s.");
        }

        return $definition;
    }

    private function currentGrant(Organisation|User $holder, EntitlementDefinition $definition): ?EntitlementGrant
    {
        if ($holder instanceof Organisation && $holder->isSuspended()) {
            return null;
        }

        return $this->grantsOf($holder)->where('feature', $definition->code)->current()
            ->orderByDesc('value')->orderByDesc('ends_at')->with('agreement')->first();
    }

    /** @return array{ended_at: string, value: int, source: string, revoked: bool}|null */
    private function recentlyEnded(Organisation|User $holder, EntitlementDefinition $definition): ?array
    {
        $since = now()->subDays(self::RECENTLY_ENDED_DAYS);
        $ended = $this->grantsOf($holder)->where('feature', $definition->code)->where('status', EntitlementGrant::APPROVED)
            ->where('starts_at', '<=', now())
            ->where(fn ($q) => $q->whereBetween('ends_at', [$since, now()])->orWhereBetween('revoked_at', [$since, now()]))
            ->get()->sortByDesc(fn (EntitlementGrant $g) => $g->endedAt()->getTimestamp())->first();

        return $ended === null ? null : [
            'ended_at' => $ended->endedAt()->toIso8601ZuluString(),
            'value' => $ended->value,
            'source' => $ended->source,
            'revoked' => $ended->revoked_at !== null && $ended->revoked_at->lt($ended->ends_at),
        ];
    }

    private function grantsOf(Organisation|User $holder)
    {
        return EntitlementGrant::query()->where($holder instanceof Organisation ? 'organisation_id' : 'user_id', $holder->getKey());
    }
}
