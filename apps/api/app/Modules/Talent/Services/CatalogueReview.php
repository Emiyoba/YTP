<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Models\CatalogueTerm;
use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\ReferenceItem;
use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Anonymous, aggregated review of custom terms (D-064, D-069, D-071).
 *
 * - Only normalised terms and counts are read; no user ids, names or
 *   profiles are ever returned. Counts below the threshold are never shown.
 * - The threshold (CatalogueTerm::REVIEW_THRESHOLD) only decides what is
 *   listed for review. It never affects whether a user can add, see or use
 *   a custom entry.
 * - Decisions change the catalogue only. A user's original entry is never
 *   replaced or removed; users are offered a link and choose.
 */
class CatalogueReview
{
    public function __construct(
        private readonly CatalogueAdmin $catalogue,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Terms used by at least the threshold number of people.
     *
     * @return Collection<string, array{term_key: string, sample: string, users: int}>
     */
    public function aggregated(string $kind, ?string $key = null): Collection
    {
        $table = $kind === 'skill' ? 'talent_skills' : 'talent_languages';

        return collect(DB::select(
            "SELECT custom_key AS term_key, count(DISTINCT user_id) AS users, mode() WITHIN GROUP (ORDER BY custom_name) AS sample
             FROM {$table} WHERE custom_key IS NOT NULL".($key !== null ? ' AND custom_key = ?' : '').'
             GROUP BY custom_key HAVING count(DISTINCT user_id) >= ?',
            $key !== null ? [$key, CatalogueTerm::REVIEW_THRESHOLD] : [CatalogueTerm::REVIEW_THRESHOLD]
        ))->mapWithKeys(fn ($r) => [$r->term_key => ['term_key' => $r->term_key, 'sample' => $r->sample, 'users' => (int) $r->users]]);
    }

    /** @return list<array<string, mixed>> */
    public function list(string $kind, string $status): array
    {
        $live = $this->aggregated($kind);

        if ($status === 'open') {
            $decided = CatalogueTerm::where('kind', $kind)->where('status', '!=', 'open')->pluck('term_key')->all();
            // Checkpoint 4.3 rule 9: actively restricted wordings are not listed (no explanation given).
            $restricted = ContentRestriction::where('kind', $kind)->where('status', 'active')->pluck('term_key')->all();
            $decided = array_merge($decided, $restricted);

            return $live->reject(fn ($t) => in_array($t['term_key'], $decided, true) || $this->inCatalogue($kind, $t['term_key']))
                ->sortByDesc('users')->values()
                ->map(fn ($t) => $t + ['status' => 'open', 'result' => null, 'reviewed_at' => null, 'note' => null])->all();
        }

        return CatalogueTerm::with(['resultingSkill', 'resultingLanguage'])->where('kind', $kind)->where('status', $status)
            ->orderByDesc('reviewed_at')->get()
            ->map(fn (CatalogueTerm $t) => [
                'term_key' => $t->term_key,
                'sample' => $t->sample,
                // Below the threshold the count is not shown (anonymity).
                'users' => $live->get($t->term_key)['users'] ?? null,
                'status' => $t->status,
                'result' => $t->resultingSkill?->name ?? $t->resultingLanguage?->name,
                'reviewed_at' => $t->reviewed_at?->toIso8601ZuluString(),
                'note' => $t->review_note,
            ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function decide(User $actor, string $kind, string $action, string $termKey, array $data): CatalogueTerm
    {
        return DB::transaction(function () use ($actor, $kind, $action, $termKey, $data) {
            $row = CatalogueTerm::where('kind', $kind)->where('term_key', $termKey)->lockForUpdate()->first();

            if ($action === 'reopen') {
                if ($row?->status !== 'dismissed') {
                    throw new ConflictHttpException('Only a dismissed term can be reopened.');
                }

                return $this->record($actor, $row, 'open', [], 'reopened');
            }

            if ($row !== null && $row->status !== 'open') {
                throw new ConflictHttpException('This term has already been decided.');
            }
            $live = $this->aggregated($kind, $termKey)->first();
            if ($live === null) {
                throw ValidationException::withMessages(['term_key' => 'This term is not available for review.']);
            }
            $row ??= new CatalogueTerm(['kind' => $kind, 'term_key' => $termKey, 'sample' => $live['sample']]);

            return match ($action) {
                'add' => $this->addSkill($actor, $row, $data),
                'alias' => $kind === 'skill' ? $this->aliasSkill($actor, $row, $data) : $this->aliasLanguage($actor, $row, $data),
                'dismiss' => $this->record($actor, $row, 'dismissed', ['review_note' => $data['note'] ?? null], 'dismissed'),
            };
        });
    }

    /** @param array<string, mixed> $data */
    private function addSkill(User $actor, CatalogueTerm $row, array $data): CatalogueTerm
    {
        if ($row->kind !== 'skill') {
            throw ValidationException::withMessages(['action' => 'Languages are added to the reference list by IAZ configuration (D-045). Link the term to a listed language instead.']);
        }
        $skill = $this->catalogue->createSkill($actor, $data, 'custom_term');
        // So the people who typed it are offered a link, keep their wording as an alias.
        if ($skill->name_key !== $row->term_key) {
            $this->catalogue->addAlias($actor, $skill, $row->sample);
        }

        return $this->record($actor, $row, 'added', ['resulting_skill_id' => $skill->id], 'added');
    }

    /** @param array<string, mixed> $data */
    private function aliasSkill(User $actor, CatalogueTerm $row, array $data): CatalogueTerm
    {
        $skill = Skill::find($data['skill_id'] ?? null);
        if ($skill === null || ! $skill->isActive()) {
            throw ValidationException::withMessages(['skill_id' => 'Choose an active catalogue skill.']);
        }
        $this->catalogue->addAlias($actor, $skill, $row->sample);

        return $this->record($actor, $row, 'aliased', ['resulting_skill_id' => $skill->id], 'aliased');
    }

    /** @param array<string, mixed> $data */
    private function aliasLanguage(User $actor, CatalogueTerm $row, array $data): CatalogueTerm
    {
        $language = Language::where('status', ReferenceItem::ACTIVE)->find($data['language_id'] ?? null);
        if ($language === null) {
            throw ValidationException::withMessages(['language_id' => 'Choose an active listed language.']);
        }

        return $this->record($actor, $row, 'aliased', ['resulting_language_id' => $language->id], 'aliased');
    }

    /** @param array<string, mixed> $attributes */
    private function record(User $actor, CatalogueTerm $row, string $status, array $attributes, string $event): CatalogueTerm
    {
        $row->fill(['status' => $status] + $attributes);
        $row->forceFill(['reviewed_by' => $actor->id, 'reviewed_at' => now()])->save();
        // Ids only: the term text is user-typed and stays out of the audit log.
        $this->audit->record("catalogue.term_{$event}", $actor, $row, metadata: array_filter([
            'term_id' => $row->id,
            'kind' => $row->kind,
            'skill_id' => $row->resulting_skill_id,
            'language_id' => $row->resulting_language_id,
        ]));

        return $row;
    }

    private function inCatalogue(string $kind, string $key): bool
    {
        return $kind === 'skill'
            ? Skill::activeMatching($key) !== null
            : TalentLanguage::referenceMatching($key) !== null;
    }
}
