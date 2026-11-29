<?php

namespace App\Modules\Talent\Moderation\Services;

use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The single mandatory filter for showing talent skills and languages to
 * anyone other than their owner (M2_PLAN §1c rule 3, D-076, D-077).
 *
 * RETURN SEMANTICS of visibleToOthers(): it EXECUTES the query and returns a
 * Collection containing only entries that are verified visible to others. It
 * is deliberately not a chainable scope: there is no public way to obtain the
 * unverified SQL-stage result, so an unverified entry cannot reach another
 * API response or serializer through this class.
 *
 *   Stage 1 (SQL):  keeps catalogue entries, custom entries whose wording has
 *                   no active restriction, and custom entries that have an
 *                   active exception for the current restriction and this
 *                   entry (candidates only).
 *   Stage 2 (PHP):  for every restricted candidate, recomputes the HMAC of the
 *                   entry's CURRENT exact wording with the exception's key
 *                   version. Missing key, unknown version or mismatch: the
 *                   entry is dropped (fail closed).
 *
 * Owners always see their own entries: owner endpoints never use this filter;
 * they use ownerStatus() to show the notice.
 */
class TalentContentVisibility
{
    public function __construct(private readonly ExceptionHasher $hasher) {}

    /**
     * @param  Builder<TalentSkill>|Builder<TalentLanguage>  $query  a query on TalentSkill or TalentLanguage
     * @return Collection<int, TalentSkill|TalentLanguage> verified visible entries only
     */
    public function visibleToOthers(Builder $query): Collection
    {
        $kind = $this->kindOf($query->getModel());
        $table = $query->getModel()->getTable();

        // Stage 1 (SQL): candidates.
        $candidates = $query->where(function (Builder $q) use ($kind, $table) {
            $q->whereNull("{$table}.custom_key")
                ->orWhereNotExists(fn ($r) => $r->selectRaw('1')->from('content_restrictions')
                    ->where('content_restrictions.kind', $kind)->where('content_restrictions.status', 'active')
                    ->whereColumn('content_restrictions.term_key', "{$table}.custom_key"))
                ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('moderation_exceptions')
                    ->join('content_restrictions', 'content_restrictions.id', '=', 'moderation_exceptions.restriction_id')
                    ->where('moderation_exceptions.entry_type', $kind)->where('moderation_exceptions.status', 'active')
                    ->whereColumn('moderation_exceptions.entry_id', "{$table}.id")
                    ->where('content_restrictions.status', 'active')
                    ->whereColumn('content_restrictions.term_key', "{$table}.custom_key"));
        })->get();

        // Stage 2 (PHP): verify every restricted candidate; fail closed.
        $restricted = $this->activeRestrictions($kind, $candidates->pluck('custom_key')->filter()->unique()->values()->all());
        if ($restricted === []) {
            return $candidates;
        }
        $exceptions = ModerationException::where('entry_type', $kind)->where('status', 'active')
            ->whereIn('entry_id', $candidates->pluck('id'))->get()->keyBy('entry_id');

        return $candidates->filter(function (Model $entry) use ($restricted, $exceptions) {
            $restriction = $entry->custom_key !== null ? ($restricted[$entry->custom_key] ?? null) : null;

            return $restriction === null || $this->exceptionHolds($exceptions->get($entry->id), $restriction, $entry);
        })->values();
    }

    /**
     * What the OWNER sees about one of their own entries. Never includes the
     * restriction reason (D-077).
     *
     * @return array{hidden_from_others: bool, exception: bool, appeal: array{status: string, case_reference: string, decision_note_for_owner: ?string}|null}
     */
    public function ownerStatus(TalentSkill|TalentLanguage $entry): array
    {
        return $this->visibilityStatus($entry) + ['appeal' => $this->latestAppeal($entry)];
    }

    /** @return array{hidden_from_others: bool, exception: bool} */
    public function visibilityStatus(TalentSkill|TalentLanguage $entry): array
    {
        $kind = $this->kindOf($entry);
        $restriction = $entry->custom_key !== null ? ($this->activeRestrictions($kind, [$entry->custom_key])[$entry->custom_key] ?? null) : null;
        if ($restriction === null) {
            return ['hidden_from_others' => false, 'exception' => false];
        }
        $exception = ModerationException::where('entry_type', $kind)->where('entry_id', $entry->id)->where('status', 'active')->first();
        $holds = $this->exceptionHolds($exception, $restriction, $entry);

        return ['hidden_from_others' => ! $holds, 'exception' => $holds];
    }

    /** @return array{status: string, case_reference: string, decision_note_for_owner: ?string}|null */
    private function latestAppeal(TalentSkill|TalentLanguage $entry): ?array
    {
        if ($entry->custom_name === null) {
            return null;
        }
        $appeal = ModerationAppeal::where('entry_type', $this->kindOf($entry))->where('entry_id', $entry->id)
            ->where('wording', $entry->custom_name)->orderByDesc('created_at')->first();

        return $appeal ? ['status' => $appeal->status, 'case_reference' => $appeal->case_reference, 'decision_note_for_owner' => $appeal->decision_note_for_owner] : null;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, ContentRestriction> term_key => active restriction
     */
    private function activeRestrictions(string $kind, array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        return ContentRestriction::where('kind', $kind)->where('status', 'active')->whereIn('term_key', $keys)
            ->get()->keyBy('term_key')->all();
    }

    private function exceptionHolds(?ModerationException $exception, ContentRestriction $restriction, Model $entry): bool
    {
        return $exception !== null
            && $exception->status === 'active'
            && $exception->restriction_id === $restriction->id
            && $exception->entry_id === $entry->id
            && $this->hasher->verify($entry->custom_name, $exception->wording_hmac, $exception->hmac_key_version);
    }

    private function kindOf(Model $model): string
    {
        return match (true) {
            $model instanceof TalentSkill => 'skill',
            $model instanceof TalentLanguage => 'language',
            default => throw new InvalidArgumentException('Only talent skills and languages are moderated.'),
        };
    }
}
