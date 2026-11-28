<?php

namespace App\Modules\Talent\Moderation\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\ReferenceItem;
use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\SkillAlias;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Moderation\Models\ContentRestrictionReasonChange;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Global restrictions on exact custom wordings (M2_PLAN §1c rules 1, 5, 10,
 * 14, 15). Never reads or reveals who uses a wording: every response is the
 * same whether or not anyone uses it. Catalogue entries are never affected.
 * Audit entries hold ids and reason codes only, never the wording.
 */
class ContentRestrictions
{
    public const CATALOGUE_OVERLAP_WARNING = 'This wording is also a catalogue skill or alias. The restriction affects custom entries only; the catalogue entry and its aliases are not affected.';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ModerationLifecycle $lifecycle,
    ) {}

    public function restrict(User $actor, string $kind, string $term, string $reason, ?string $note, bool $confirmOverlap): ContentRestriction
    {
        $key = TermKey::of($term);
        if (mb_strlen($key) < 1) {
            throw ValidationException::withMessages(['term' => 'Enter the exact wording to restrict.']);
        }
        if ($this->overlapsCatalogue($kind, $key) && ! $confirmOverlap) {
            throw ValidationException::withMessages(['confirm_catalogue_overlap' => self::CATALOGUE_OVERLAP_WARNING]);
        }

        return DB::transaction(function () use ($actor, $kind, $key, $reason, $note) {
            $existing = ContentRestriction::where('kind', $kind)->where('term_key', $key)->where('status', 'active')->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing; // already restricted: same outcome, no duplicate
            }
            $restriction = ContentRestriction::create([
                'kind' => $kind, 'term_key' => $key, 'reason' => $reason, 'internal_note' => $note,
                'status' => 'active', 'restricted_by' => $actor->id, 'restricted_at' => now(),
            ]);
            $this->audit->record('moderation.term_restricted', $actor, $restriction, metadata: [
                'restriction_id' => $restriction->id, 'kind' => $kind, 'reason' => $reason,
            ]);

            return $restriction;
        });
    }

    public function correctReason(User $actor, ContentRestriction $restriction, string $reason, string $rationale): ContentRestriction
    {
        if (! $restriction->isActive()) {
            throw new ConflictHttpException('Only an active restriction can be corrected.');
        }
        if ($restriction->reason === $reason) {
            throw ValidationException::withMessages(['reason' => 'Choose a different reason.']);
        }

        return DB::transaction(function () use ($actor, $restriction, $reason, $rationale) {
            $previous = $restriction->reason;
            ContentRestrictionReasonChange::create([
                'restriction_id' => $restriction->id, 'previous_reason' => $previous, 'new_reason' => $reason,
                'rationale' => $rationale, 'changed_by' => $actor->id, 'changed_at' => now(),
            ]);
            $restriction->update(['reason' => $reason]);
            // Existing valid exceptions stay in force.
            $this->audit->record('moderation.reason_corrected', $actor, $restriction, metadata: [
                'restriction_id' => $restriction->id, 'previous_reason' => $previous, 'new_reason' => $reason,
            ]);

            return $restriction;
        });
    }

    /** Lifting supersedes pending appeals and ends exceptions under this restriction. */
    public function lift(User $actor, ContentRestriction $restriction, ?string $note): ContentRestriction
    {
        return DB::transaction(function () use ($actor, $restriction, $note) {
            $restriction = ContentRestriction::whereKey($restriction->id)->lockForUpdate()->firstOrFail();
            if (! $restriction->isActive()) {
                throw new ConflictHttpException('This restriction has already been lifted.');
            }
            $restriction->update(['status' => 'lifted', 'lifted_by' => $actor->id, 'lifted_at' => now(), 'lift_internal_note' => $note]);

            foreach (ModerationAppeal::where('restriction_id', $restriction->id)->where('status', 'pending')->get() as $appeal) {
                $appeal->update(['status' => 'superseded']);
                $this->audit->record('talent.appeal_superseded', $actor, $appeal, metadata: ['appeal_id' => $appeal->id, 'cause' => 'restriction_lifted']);
            }
            $this->lifecycle->endExceptionsForRestriction($restriction->id, 'restriction_lifted', $actor);
            $this->audit->record('moderation.term_lifted', $actor, $restriction, metadata: ['restriction_id' => $restriction->id, 'kind' => $restriction->kind]);

            return $restriction;
        });
    }

    /** Whether the exact wording is also a catalogue skill name or alias (or a listed language name). */
    public function overlapsCatalogue(string $kind, string $key): bool
    {
        if ($kind === 'skill') {
            return Skill::where('name_key', $key)->exists() || SkillAlias::where('alias_key', $key)->exists();
        }

        return Language::where('status', ReferenceItem::ACTIVE)->get()->contains(
            fn (Language $l) => TermKey::of($l->name) === $key || collect($l->alternative_names ?? [])->contains(fn ($n) => TermKey::of($n) === $key)
        );
    }

    /** For the catalogue safeguard (rule 9): is this exact skill wording actively restricted? */
    public static function skillWordingRestricted(string $key): bool
    {
        return ContentRestriction::where('kind', 'skill')->where('term_key', $key)->where('status', 'active')->exists();
    }
}
