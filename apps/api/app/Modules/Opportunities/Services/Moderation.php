<?php

namespace App\Modules\Opportunities\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Opportunities\Models\OpportunityAppeal;
use App\Modules\Opportunities\Models\OpportunityModerationAction;
use App\Modules\Opportunities\Models\OpportunityReport;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\Posting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reporting and moderation of opportunities (M3.6, D-102, D-110). Proportionate, not pre-approval
 * (D-068): verified organisations' postings go live at once; moderation acts on reports and on
 * automatic flags. Every action needs a reason, is audited, is shown to the organisation and can be
 * appealed once; an appeal is decided by a different person. Reporters stay anonymous to the
 * organisation.
 */
class Moderation
{
    /** Wording that suggests applicants are asked for money (item D3). */
    private const MONEY_PATTERNS = [
        '/\b(application|registration|processing|training|interview|admin(istration)?|placement|joining|medical)\s+fees?\b/i',
        '/\b(pay|send|deposit|transfer)\b[^.\n]{0,40}\b(k\s?\d|zmw|kwacha|money|fees?|airtel\s*money|mtn\s*money|mobile\s*money|zamtel\s*kwacha)\b/i',
    ];

    private const EMAIL = '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i';

    private const PHONE = '/(\+?\d[\d\s().-]{7,}\d)/';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly OpportunityNotifier $notifier,
    ) {}

    /**
     * A signed-in person reports a public posting or a verified organisation, or (M3.7) an invitation
     * they received, which is reported as its organisation with the invitation attached. A repeat
     * while the first report about the same target is open adds nothing.
     */
    public function report(User $reporter, ?Posting $posting, Organisation $organisation, string $reason, ?string $details, ?string $invitationId = null): OpportunityReport
    {
        $duplicate = OpportunityReport::where('reporter_id', $reporter->id)->where('organisation_id', $organisation->id)->where('status', 'open')
            ->when($posting, fn ($q) => $q->where('posting_id', $posting->id), fn ($q) => $q->whereNull('posting_id'))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['report' => 'You have already reported this. The YTP team will look at it.']);
        }
        try {
            // Its own savepoint: a simultaneous duplicate fails here without breaking any outer transaction.
            $report = DB::transaction(fn () => OpportunityReport::create([
                'reporter_id' => $reporter->id, 'automatic' => false, 'organisation_id' => $organisation->id,
                'posting_id' => $posting?->id, 'invitation_id' => $invitationId, 'reason' => $reason, 'details' => $details,
            ]));
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'opportunity_reports_open_person_unique')) {
                throw ValidationException::withMessages(['report' => 'You have already reported this. The YTP team will look at it.']);
            }
            throw $e;
        }
        // The reporter is recorded for misuse checks; organisations never see who reported.
        $this->audit->record('opportunity.reported', $reporter, $report, metadata: [
            'report_id' => $report->id, 'organisation_id' => $organisation->id, 'posting_id' => $posting?->id, 'invitation_id' => $invitationId, 'reason' => $reason,
        ]);

        return $report;
    }

    /**
     * Automatic flags on a published posting: wording asking applicants for money, or contact details
     * in the title. Each creates one open report; the posting stays live until a moderator acts.
     *
     * @return list<string> the reasons flagged
     */
    public function autoFlag(Posting $posting): array
    {
        if ($posting->status !== Posting::PUBLISHED) {
            return [];
        }
        $flags = [];
        $text = implode("\n", array_filter([$posting->title, $posting->description, $posting->responsibilities, $posting->requirements]));
        foreach (self::MONEY_PATTERNS as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $flags['asks_for_money'] = 'Wording found: "'.mb_substr(trim($m[0]), 0, 80).'"';
                break;
            }
        }
        if (preg_match(self::EMAIL, $posting->title) || preg_match(self::PHONE, $posting->title)) {
            $flags['contact_in_title'] = 'The title contains an email address or phone number.';
        }
        foreach ($flags as $reason => $details) {
            $exists = OpportunityReport::where('posting_id', $posting->id)->where('reason', $reason)->where('automatic', true)->where('status', 'open')->exists();
            if (! $exists) {
                $report = OpportunityReport::create([
                    'reporter_id' => null, 'automatic' => true, 'organisation_id' => $posting->organisation_id,
                    'posting_id' => $posting->id, 'reason' => $reason, 'details' => $details,
                ]);
                $this->audit->record('opportunity.flagged', null, $report, metadata: ['report_id' => $report->id, 'posting_id' => $posting->id, 'reason' => $reason]);
            }
        }

        return array_keys($flags);
    }

    /**
     * A moderator's action. Hiding is reversible by a moderator; removal only by an appeal; a
     * suspension hides all the organisation's postings and stops publishing and applications. Open
     * reports on the target are marked as actioned.
     */
    public function act(User $moderator, Organisation $organisation, ?Posting $posting, string $action, string $reason): OpportunityModerationAction
    {
        return DB::transaction(function () use ($moderator, $organisation, $posting, $action, $reason) {
            $org = Organisation::whereKey($organisation->id)->lockForUpdate()->firstOrFail();
            $target = $posting ? Posting::where('organisation_id', $org->id)->whereKey($posting->id)->lockForUpdate()->firstOrFail() : null;

            match ($action) {
                'hide_posting' => $this->setPosting($target, Posting::VISIBLE, Posting::HIDDEN),
                'remove_posting' => $this->setPosting($target, null, Posting::REMOVED),
                'restore_posting' => $this->setPosting($target, Posting::HIDDEN, Posting::VISIBLE),
                'suspend_organisation' => $org->isSuspended() ? abort(409, 'This organisation is already suspended.') : $org->forceFill(['suspended_at' => now()])->save(),
                'lift_suspension' => ! $org->isSuspended() ? abort(409, 'This organisation is not suspended.') : $org->forceFill(['suspended_at' => null])->save(),
            };

            $record = OpportunityModerationAction::create([
                'organisation_id' => $org->id, 'posting_id' => $target?->id, 'action' => $action, 'reason' => $reason, 'moderator_id' => $moderator->id,
                'reverses_id' => $this->reversedAction($org->id, $target?->id, $action),
            ]);
            if (in_array($action, OpportunityModerationAction::RESTRICTING, true)) {
                OpportunityReport::where('organisation_id', $org->id)->where('status', 'open')
                    ->when($target, fn ($q) => $q->where('posting_id', $target->id))
                    ->update(['status' => 'actioned', 'handled_by' => $moderator->id, 'handled_at' => now(), 'updated_at' => now()]);
            }
            $this->audit->record('opportunity.moderated', $moderator, $record, metadata: [
                'action_id' => $record->id, 'action' => $action, 'organisation_id' => $org->id, 'posting_id' => $target?->id,
            ]);
            $this->notifier->moderationAction($record);

            return $record;
        });
    }

    /** Closes the open reports on a target without action. */
    public function dismiss(User $moderator, Organisation $organisation, ?Posting $posting): int
    {
        $count = OpportunityReport::where('organisation_id', $organisation->id)->where('status', 'open')
            ->when($posting, fn ($q) => $q->where('posting_id', $posting->id), fn ($q) => $q->whereNull('posting_id'))
            ->update(['status' => 'dismissed', 'handled_by' => $moderator->id, 'handled_at' => now(), 'updated_at' => now()]);
        abort_if($count === 0, 409, 'There are no open reports on this.');
        $this->audit->record('opportunity.reports_dismissed', $moderator, null, metadata: [
            'organisation_id' => $organisation->id, 'posting_id' => $posting?->id, 'reports' => $count,
        ]);

        return $count;
    }

    /** An owner asks for a restricting action to be reviewed (once per action, while it still applies). */
    public function appeal(User $owner, OpportunityModerationAction $action, string $message): OpportunityAppeal
    {
        return DB::transaction(function () use ($owner, $action, $message) {
            $locked = OpportunityModerationAction::whereKey($action->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->action, OpportunityModerationAction::RESTRICTING, true) || $locked->reversal()->exists()) {
                abort(409, 'This action can no longer be appealed.');
            }
            if (OpportunityAppeal::where('action_id', $locked->id)->exists()) {
                abort(409, 'A review of this action has already been requested.');
            }
            $appeal = OpportunityAppeal::create(['action_id' => $locked->id, 'organisation_id' => $locked->organisation_id, 'submitted_by' => $owner->id, 'message' => $message]);
            $this->audit->record('opportunity.appealed', $owner, $appeal, metadata: ['appeal_id' => $appeal->id, 'action_id' => $locked->id]);

            return $appeal;
        });
    }

    /**
     * A different moderator decides the appeal. Overturning reverses the action (a new action that
     * points to it); upholding leaves it in place.
     */
    public function decideAppeal(User $moderator, OpportunityAppeal $appeal, string $decision, string $reason): OpportunityAppeal
    {
        return DB::transaction(function () use ($moderator, $appeal, $decision, $reason) {
            $locked = OpportunityAppeal::with('action')->whereKey($appeal->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->status !== 'pending', 409, 'This appeal has already been decided.');
            abort_if($locked->action->moderator_id === $moderator->id, 403, 'You took this action, so another moderator must decide the appeal.');
            if (OrganisationMember::where('organisation_id', $locked->organisation_id)->where('user_id', $moderator->id)->exists()) {
                abort(403, 'You belong to this organisation, so another moderator must decide the appeal.');
            }
            $locked->forceFill(['status' => $decision, 'decided_by' => $moderator->id, 'decision_reason' => $reason, 'decided_at' => now()])->save();
            if ($decision === 'overturned') {
                $this->reverse($moderator, $locked->action, 'Appeal overturned: '.$reason);
            }
            $this->audit->record('opportunity.appeal_decided', $moderator, $locked, metadata: ['appeal_id' => $locked->id, 'decision' => $decision]);
            $this->notifier->appealDecided($locked);

            return $locked;
        });
    }

    /** Can this posting take applications now (open, visible, organisation not suspended)? */
    public static function acceptsApplications(Posting $posting): bool
    {
        return $posting->isOpen() && $posting->moderation_status === Posting::VISIBLE
            && ! $posting->organisation()->value('suspended_at');
    }

    private function reverse(User $moderator, OpportunityModerationAction $action, string $reason): void
    {
        $org = Organisation::whereKey($action->organisation_id)->lockForUpdate()->firstOrFail();
        $posting = $action->posting_id ? Posting::whereKey($action->posting_id)->lockForUpdate()->first() : null;
        $undo = match ($action->action) {
            'hide_posting', 'remove_posting' => 'restore_posting',
            'suspend_organisation' => 'lift_suspension',
        };
        if ($undo === 'restore_posting' && $posting !== null && $posting->moderation_status !== Posting::VISIBLE) {
            DB::selectOne("SELECT set_config('ytp.moderation_reverse', 'on', true)");
            $posting->forceFill(['moderation_status' => Posting::VISIBLE])->save();
            DB::selectOne("SELECT set_config('ytp.moderation_reverse', '', true)");
        } elseif ($undo === 'lift_suspension' && $org->isSuspended()) {
            $org->forceFill(['suspended_at' => null])->save();
        }
        $record = OpportunityModerationAction::create([
            'organisation_id' => $org->id, 'posting_id' => $posting?->id, 'action' => $undo, 'reason' => $reason,
            'moderator_id' => $moderator->id, 'reverses_id' => $action->id,
        ]);
        $this->audit->record('opportunity.moderated', $moderator, $record, metadata: [
            'action_id' => $record->id, 'action' => $undo, 'organisation_id' => $org->id, 'posting_id' => $posting?->id, 'reverses' => $action->id,
        ]);
    }

    private function setPosting(?Posting $posting, ?string $from, string $to): void
    {
        abort_if($posting === null, 422, 'Choose the posting.');
        if (($from !== null && $posting->moderation_status !== $from) || $posting->moderation_status === $to || $posting->moderation_status === Posting::REMOVED) {
            abort(409, match (true) {
                $posting->moderation_status === Posting::REMOVED => 'This posting was removed; only an appeal decision can restore it.',
                $to === Posting::VISIBLE => 'This posting is not hidden.',
                default => 'This posting is already '.$posting->moderation_status.'.',
            });
        }
        $posting->forceFill(['moderation_status' => $to])->save();
    }

    /** For a restoring action, the latest restricting action it reverses (shown as reversed). */
    private function reversedAction(string $organisationId, ?string $postingId, string $action): ?string
    {
        $restricting = match ($action) {
            'restore_posting' => ['hide_posting'],
            'lift_suspension' => ['suspend_organisation'],
            default => null,
        };
        if ($restricting === null) {
            return null;
        }

        return OpportunityModerationAction::where('organisation_id', $organisationId)
            ->when($postingId, fn ($q) => $q->where('posting_id', $postingId), fn ($q) => $q->whereNull('posting_id'))
            ->whereIn('action', $restricting)->whereDoesntHave('reversal')->latest('created_at')->value('id');
    }
}
