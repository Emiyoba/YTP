<?php

namespace App\Modules\Opportunities\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Opportunities\Http\Requests\SavePostingRequest;
use App\Modules\Opportunities\Jobs\MatchNewOpportunity;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\PostingRevision;
use App\Modules\Opportunities\Models\PostingSkill;
use App\Modules\Talent\Support\TermKey;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Job and internship postings (M3.3, D-102, D-105). Any member may create postings; owners manage
 * every posting of the organisation and recruiters the ones they created. Only a verified
 * organisation publishes. After publication the type is fixed and changes to the core terms are
 * recorded; a closed posting is frozen. Audit entries carry ids and field names only.
 */
class Postings
{
    /** Labels for the fields a draft still needs, in the order a form shows them. */
    public const FIELD_LABELS = [
        'description' => 'Description',
        'responsibilities' => 'Responsibilities',
        'requirements' => 'Requirements',
        'experience_level' => 'Experience level',
        'work_arrangement' => 'Work arrangement',
        'province_id' => 'Province',
        'employment_type' => 'Employment type',
        'openings' => 'Number of openings',
        'closes_at' => 'Closing date',
        'duration_weeks' => 'Duration in weeks',
        'is_paid' => 'Paid or unpaid',
        'pay_min' => 'Stipend amount',
        'supervisor_role' => 'Supervisor',
        'learning_objectives' => 'Learning objectives',
        'counts_as_attachment' => 'Whether it counts as an attachment',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Organisations $organisations,
        private readonly Moderation $moderation,
        private readonly OpportunityNotifier $notifier,
    ) {}

    /** The caller's membership and the posting, or 404 (the posting must belong to the organisation). */
    public function find(User $user, string $organisationId, string $postingId): array
    {
        $member = $this->organisations->membership($user, $organisationId);
        $posting = Posting::where('organisation_id', $organisationId)->whereKey($postingId)->first();
        abort_if($posting === null, 404);

        return [$member, $posting];
    }

    /** Owners manage every posting; recruiters the ones they created. */
    public function canManage(OrganisationMember $member, Posting $posting): bool
    {
        return $member->isOwner() || ($posting->created_by !== null && $posting->created_by === $member->user_id);
    }

    public function assertCanManage(OrganisationMember $member, Posting $posting): void
    {
        abort_unless($this->canManage($member, $posting), 403, 'Only an owner or the person who created this posting can change it.');
    }

    /** @param array<string, mixed> $data */
    public function create(User $user, Organisation $organisation, array $data): Posting
    {
        return DB::transaction(function () use ($user, $organisation, $data) {
            Organisation::whereKey($organisation->id)->lockForUpdate()->firstOrFail();
            $open = Posting::where('organisation_id', $organisation->id)->whereIn('status', [Posting::DRAFT, Posting::PUBLISHED])->count();
            if ($open >= Posting::MAX_OPEN_PER_ORGANISATION) {
                throw ValidationException::withMessages(['limit' => 'An organisation can have at most '.Posting::MAX_OPEN_PER_ORGANISATION.' draft and published postings. Close or delete some first.']);
            }
            $skills = $data['skills'] ?? null;
            unset($data['skills']);
            $posting = new Posting($data);
            $posting->organisation_id = $organisation->id;
            $posting->created_by = $user->id;
            $this->normalise($posting);
            $posting->save();
            if ($skills !== null) {
                $this->syncSkills($posting, $skills);
            }
            $this->audit->record('posting.created', $user, $posting, metadata: ['organisation_id' => $organisation->id, 'posting_id' => $posting->id, 'type' => $posting->type]);

            return $posting;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $user, Posting $posting, array $data): Posting
    {
        return DB::transaction(function () use ($user, $posting, $data) {
            $locked = Posting::whereKey($posting->id)->lockForUpdate()->firstOrFail();
            if ($locked->moderation_status === Posting::REMOVED) {
                abort(409, 'This posting was removed by YTP and cannot be changed. You can ask for a review of the decision.');
            }
            if (in_array($locked->status, [Posting::CLOSED, Posting::ARCHIVED], true) || ($locked->status === Posting::PUBLISHED && ! $locked->isOpen())) {
                abort(409, 'A closed posting cannot be changed.');
            }
            $skills = $data['skills'] ?? null;
            unset($data['skills']);
            $before = $locked->only(Posting::CORE_TERMS);
            $locked->fill($data);
            if ($locked->status !== Posting::DRAFT && $locked->isDirty('type')) {
                throw ValidationException::withMessages(['type' => 'The type of a published posting cannot change.']);
            }
            $this->normalise($locked);
            if ($locked->status === Posting::PUBLISHED) {
                $this->assertPublishable($locked, partial: true);
            }
            $changed = array_keys($locked->getDirty());
            $skillsChanged = $skills !== null && $this->syncSkills($locked, $skills);
            if ($changed !== []) {
                $locked->save();
            }
            if ($skillsChanged) {
                $changed[] = 'skills';
            }
            if ($changed === []) {
                return $locked;
            }
            $this->audit->record('posting.updated', $user, $locked, metadata: ['posting_id' => $locked->id, 'fields' => $changed]);
            $this->moderation->autoFlag($locked); // M3.6: flags only while published

            // After publication, changes to the core terms are recorded and shown (applicants are told from M3.5).
            if ($locked->status === Posting::PUBLISHED) {
                $terms = [];
                foreach (Posting::CORE_TERMS as $field) {
                    $from = $this->termValue($before[$field]);
                    $to = $this->termValue($locked->{$field});
                    if ($from !== $to) {
                        $terms[$field] = ['from' => $from, 'to' => $to];
                    }
                }
                if ($terms !== []) {
                    PostingRevision::create(['posting_id' => $locked->id, 'actor_id' => $user->id, 'changes' => $terms]);
                    $this->audit->record('posting.terms_changed', $user, $locked, metadata: ['posting_id' => $locked->id, 'fields' => array_keys($terms)]);
                }
            }

            return $locked;
        });
    }

    /** Publishes a complete draft of a verified organisation, with the no-fees confirmation (item D3). */
    public function publish(User $user, Posting $posting): Posting
    {
        return DB::transaction(function () use ($user, $posting) {
            $organisation = Organisation::whereKey($posting->organisation_id)->lockForUpdate()->firstOrFail();
            $locked = Posting::whereKey($posting->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Posting::DRAFT) {
                abort(409, 'Only a draft can be published.');
            }
            if ($organisation->isSuspended()) {
                abort(409, 'Your organisation is suspended by YTP and cannot publish. See the moderation notice for the reason and how to ask for a review.');
            }
            if (! $organisation->isVerified()) {
                abort(409, 'Only a verified organisation can publish. Your organisation can keep this posting as a draft until it is verified.');
            }
            $this->assertPublishable($locked);
            $locked->forceFill([
                'status' => Posting::PUBLISHED,
                'published_at' => now(),
                'no_fees_confirmed_at' => now(),
                'opens_on' => $locked->opens_on ?? now(SavePostingRequest::TIMEZONE)->startOfDay(),
            ])->save();
            $this->audit->record('posting.published', $user, $locked, metadata: ['posting_id' => $locked->id, 'organisation_id' => $locked->organisation_id]);
            // M3.6: automatic flags (money requests, contact details in the title); the posting stays live.
            $this->moderation->autoFlag($locked);
            // M3.10.2–M3.10.3: alerts and recommendations straight away (queued after commit).
            MatchNewOpportunity::dispatch($locked->id)->afterCommit();

            return $locked;
        });
    }

    /** Closes a published posting by hand; no applications after that. */
    public function close(User $user, Posting $posting): Posting
    {
        return DB::transaction(function () use ($user, $posting) {
            $locked = Posting::whereKey($posting->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Posting::PUBLISHED) {
                abort(409, 'Only a published posting can be closed.');
            }
            $reason = $locked->isOpen() ? 'by_hand' : 'deadline';
            $locked->forceFill(['status' => Posting::CLOSED, 'closed_at' => now(), 'closed_reason' => $reason])->save();
            $this->audit->record('posting.closed', $user, $locked, metadata: ['posting_id' => $locked->id, 'reason' => $reason]);

            return $locked;
        });
    }

    public function archive(User $user, Posting $posting): Posting
    {
        return DB::transaction(function () use ($user, $posting) {
            $locked = Posting::whereKey($posting->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Posting::CLOSED) {
                abort(409, 'Only a closed posting can be archived.');
            }
            $locked->forceFill(['status' => Posting::ARCHIVED, 'archived_at' => now()])->save();
            $this->audit->record('posting.archived', $user, $locked, metadata: ['posting_id' => $locked->id]);

            return $locked;
        });
    }

    /** Only drafts are deleted. */
    public function delete(User $user, Posting $posting): void
    {
        DB::transaction(function () use ($user, $posting) {
            $locked = Posting::whereKey($posting->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Posting::DRAFT) {
                abort(409, 'Only a draft can be deleted. Close a published posting instead.');
            }
            $locked->delete();
            $this->audit->record('posting.deleted', $user, null, metadata: ['posting_id' => $locked->id, 'organisation_id' => $locked->organisation_id]);
        });
    }

    /** Published postings past their closing date are closed (scheduled every five minutes). */
    /**
     * M3.9.2 (D-128): a new draft with the same content, skills and questions; dates cleared. Not for a
     * posting removed by YTP. Counts towards the open postings limit.
     */
    public function copy(User $user, Posting $posting): Posting
    {
        if ($posting->moderation_status === Posting::REMOVED) {
            abort(409, 'This posting was removed by YTP and cannot be copied.');
        }
        $skills = PostingSkill::where('posting_id', $posting->id)->orderBy('position')->get()
            ->map(fn (PostingSkill $s) => $s->skill_id ? ['skill_id' => $s->skill_id] : ['custom_name' => $s->custom_name])->all();
        $data = collect($posting->only(array_diff((new Posting)->getFillable(), ['opens_on', 'closes_at'])))->all();
        $data['skills'] = $skills;

        return DB::transaction(function () use ($user, $posting, $data) {
            $organisation = Organisation::findOrFail($posting->organisation_id);
            $copy = $this->create($user, $organisation, $data);
            $this->audit->record('posting.copied', $user, $copy, metadata: ['posting_id' => $copy->id, 'source_posting_id' => $posting->id]);

            return $copy;
        });
    }

    /** Whether a closed posting may be reopened now (J5), with the reason when not. */
    public function reopenRefusal(Posting $posting): ?string
    {
        return match (true) {
            // Past its closing date but not yet swept: closed at the deadline.
            $posting->status === Posting::PUBLISHED && ! $posting->isOpen() => 'Only a posting closed early can be reopened. Copy this posting to advertise it again.',
            $posting->status !== Posting::CLOSED => 'Only a closed posting can be reopened.',
            $posting->closed_reason !== 'by_hand' => 'Only a posting closed early can be reopened. Copy this posting to advertise it again.',
            $posting->reopen_count > 0 => 'A posting can be reopened only once. Copy this posting to advertise it again.',
            $posting->closed_at === null || $posting->closed_at->lt(now()->subDays(Posting::REOPEN_DAYS)) => 'A posting can be reopened only within '.Posting::REOPEN_DAYS.' days of closing. Copy this posting to advertise it again.',
            $posting->moderation_status !== Posting::VISIBLE => 'This posting was hidden or removed by YTP and cannot be reopened.',
            default => null,
        };
    }

    /** M3.9.2 (J5): reopens a posting closed early, once, with a new closing date. Recorded as a terms change. */
    public function reopen(User $user, Posting $posting, CarbonInterface $closesAt): Posting
    {
        return DB::transaction(function () use ($user, $posting, $closesAt) {
            $organisation = Organisation::whereKey($posting->organisation_id)->lockForUpdate()->firstOrFail();
            $locked = Posting::whereKey($posting->id)->lockForUpdate()->firstOrFail();
            if (($refusal = $this->reopenRefusal($locked)) !== null) {
                abort(409, $refusal);
            }
            if ($organisation->isSuspended() || ! $organisation->isVerified()) {
                abort(409, 'Only a verified organisation that is not suspended can reopen a posting.');
            }
            if ($closesAt->isPast() || $closesAt->greaterThan(now()->addDays(Posting::MAX_DAYS_OPEN + 1))) {
                throw ValidationException::withMessages(['closing_date' => 'The closing date must be in the future and at most '.Posting::MAX_DAYS_OPEN.' days ahead.']);
            }
            $open = Posting::where('organisation_id', $organisation->id)->whereIn('status', [Posting::DRAFT, Posting::PUBLISHED])->count();
            if ($open >= Posting::MAX_OPEN_PER_ORGANISATION) {
                throw ValidationException::withMessages(['limit' => 'An organisation can have at most '.Posting::MAX_OPEN_PER_ORGANISATION.' draft and published postings. Close or delete some first.']);
            }
            $before = $this->termValue($locked->closes_at);
            $locked->forceFill([
                'status' => Posting::PUBLISHED, 'closes_at' => $closesAt, 'closed_at' => null, 'closed_reason' => null,
                'reopened_at' => now(), 'reopen_count' => 1,
            ])->save();
            PostingRevision::create(['posting_id' => $locked->id, 'actor_id' => $user->id, 'changes' => ['closes_at' => ['from' => $before, 'to' => $this->termValue($locked->closes_at)]]]);
            $this->audit->record('posting.reopened', $user, $locked, metadata: ['posting_id' => $locked->id, 'organisation_id' => $locked->organisation_id]);

            return $locked;
        });
    }

    public function closeExpired(): int
    {
        $count = 0;
        foreach (Posting::where('status', Posting::PUBLISHED)->where('closes_at', '<=', now())->pluck('id') as $id) {
            $count += DB::transaction(function () use ($id) {
                $locked = Posting::whereKey($id)->lockForUpdate()->first();
                if ($locked === null || $locked->status !== Posting::PUBLISHED || $locked->closes_at->isFuture()) {
                    return 0;
                }
                $locked->forceFill(['status' => Posting::CLOSED, 'closed_at' => now(), 'closed_reason' => 'deadline'])->save();
                $this->audit->record('posting.closed', null, $locked, metadata: ['posting_id' => $locked->id, 'reason' => 'deadline']);
                $this->notifier->postingClosed($locked);

                return 1;
            });
        }

        return $count;
    }

    /** Field-level checks on the merged posting; complete ones too when publishing (`partial` for edits). */
    private function assertPublishable(Posting $posting, bool $partial = false): void
    {
        $missing = $posting->missingForPublication();
        if ($missing !== []) {
            throw ValidationException::withMessages(array_merge(
                ['publish' => 'Complete these before publishing: '.implode(', ', array_map(fn (string $f) => self::FIELD_LABELS[$f] ?? $f, $missing)).'.'],
                array_fill_keys($missing, 'This is needed to publish.'),
            ));
        }
        $latest = now()->addDays(Posting::MAX_DAYS_OPEN + 1);
        if ($posting->closes_at->isPast() || ((! $partial || $posting->isDirty('closes_at')) && $posting->closes_at->greaterThan($latest))) {
            throw ValidationException::withMessages(['closes_at' => 'The closing date must be in the future and at most '.Posting::MAX_DAYS_OPEN.' days ahead.']);
        }
    }

    /** Keeps pay and internship fields consistent on the merged posting. */
    private function normalise(Posting $posting): void
    {
        if ($posting->type === 'job') {
            $posting->is_paid = null;
            $posting->duration_weeks = null;
            $posting->supervisor_role = null;
            $posting->learning_objectives = null;
            $posting->counts_as_attachment = null;
        }
        if ($posting->pay_max !== null && $posting->pay_min === null) {
            throw ValidationException::withMessages(['pay_min' => 'Give the lowest amount, or a single amount, first.']);
        }
        if ($posting->pay_max !== null && $posting->pay_max < $posting->pay_min) {
            throw ValidationException::withMessages(['pay_max' => 'The highest amount must be at least the lowest amount.']);
        }
        if (($posting->pay_min === null) !== ($posting->pay_period === null)) {
            throw ValidationException::withMessages(['pay_period' => $posting->pay_min === null
                ? 'Give an amount for this period, or clear the period.'
                : 'Say whether the amount is per hour, month or year.']);
        }
        if ($posting->is_paid === false && $posting->pay_min !== null) {
            throw ValidationException::withMessages(['pay_min' => 'An unpaid internship has no pay amount.']);
        }
    }

    /**
     * Replaces the posting's skills with the list given (order kept, duplicates dropped).
     *
     * @param  list<array{skill_id?: ?string, custom_name?: ?string}>  $skills
     * @return bool whether anything changed
     */
    private function syncSkills(Posting $posting, array $skills): bool
    {
        $rows = [];
        $seen = [];
        foreach ($skills as $skill) {
            if (! empty($skill['skill_id'])) {
                $key = 'id:'.$skill['skill_id'];
                $row = ['skill_id' => $skill['skill_id'], 'custom_name' => null, 'custom_key' => null];
            } else {
                $name = (string) $skill['custom_name'];
                $key = 'custom:'.TermKey::of($name);
                $row = ['skill_id' => null, 'custom_name' => $name, 'custom_key' => TermKey::of($name)];
            }
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $rows[] = $row;
            }
        }
        $current = PostingSkill::where('posting_id', $posting->id)->orderBy('position')->get()
            ->map(fn (PostingSkill $s) => ['skill_id' => $s->skill_id, 'custom_name' => $s->custom_name, 'custom_key' => $s->custom_key])->all();
        if ($current === $rows) {
            return false;
        }
        PostingSkill::where('posting_id', $posting->id)->delete();
        foreach ($rows as $position => $row) {
            PostingSkill::create($row + ['posting_id' => $posting->id, 'position' => $position]);
        }
        // M3.4: the skill names feed the full-text search.
        $names = PostingSkill::with('skill')->where('posting_id', $posting->id)->orderBy('position')->get()
            ->map(fn (PostingSkill $s) => $s->skill?->name ?? $s->custom_name)->implode(' ');
        Posting::whereKey($posting->id)->update(['skills_text' => $names === '' ? null : $names]);

        return true;
    }

    private function termValue(mixed $value): mixed
    {
        return $value instanceof \DateTimeInterface ? $value->format(DATE_ATOM) : $value;
    }
}
