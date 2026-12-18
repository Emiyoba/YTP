<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Learning\Models\LearningAppeal as Appeal;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningHiddenItem as Hidden;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Learning\Models\LearningModerationAction as Action;
use App\Modules\Learning\Models\LearningProvider as Provider;
use App\Modules\Learning\Models\LearningReport as Report;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Moderation in the Learning Centre (M8.10, N8 to N12, D-262), on the M7.9a pattern: proportionate actions, each
 * with a reason the provider sees, audited and emailed (the email can't be turned off, N3); one appeal per
 * restricting action, decided by a different moderator who did not take it, is not the trainer concerned and is not
 * a member of the organisation concerned (N11). Moderators never act on their own provider (N12). Reversals are new
 * actions that point to the one they reverse.
 */
class LearningModeration
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Providers $providers,
        private readonly LearningKeys $keys,
        private readonly LearnerNotices $learners,
        private readonly LearningReports $reports,
    ) {}

    /** @param array{action: string, target_id: string, reason: string, report_id?: ?string} $data */
    public function act(User $moderator, array $data): Action
    {
        $name = $data['action'];
        $type = Action::ACTIONS[$name] ?? abort(422, 'Choose an action.');
        $reason = trim($data['reason']);
        $reportId = $data['report_id'] ?? null;

        $action = DB::transaction(function () use ($moderator, $name, $type, $data, $reason, $reportId) {
            if ($reportId !== null) {
                Report::whereKey($reportId)->lockForUpdate()->firstOrFail();
            }
            $provider = $this->providerOf($type, $data['target_id']);
            $this->notOwn($moderator, $provider, 'act on');
            $this->check($name, $data['target_id']);
            $action = Action::create([
                'target_type' => $type, 'target_id' => $data['target_id'], 'provider_id' => $provider->id, 'organisation_id' => $provider->organisation_id,
                'action' => $name, 'reason' => $reason, 'moderator_id' => $moderator->id, 'report_id' => $reportId,
                'reverses_id' => $this->reversed($type, $data['target_id'], $name),
            ]);
            $this->apply($moderator, $action);
            $this->closeReports($moderator, $action, $reportId);
            $this->audit->record('learning.moderated', $moderator, $action, metadata: [
                'action_id' => $action->id, 'action' => $name, 'target_type' => $type, 'target_id' => $data['target_id'], 'report_id' => $reportId,
            ]);

            return $action;
        });
        $this->notify($action);

        return $action;
    }

    public function dismiss(User $moderator, string $reportId): Report
    {
        return DB::transaction(function () use ($moderator, $reportId) {
            $report = Report::with('provider')->whereKey($reportId)->lockForUpdate()->firstOrFail();
            abort_unless($report->isOpen(), 409, 'This report has already been handled.');
            if ($report->provider !== null) {
                $this->notOwn($moderator, $report->provider, 'handle');
            }
            $report->forceFill(['status' => Report::DISMISSED, 'handled_by' => $moderator->id, 'handled_at' => now()])->save();
            $this->audit->record('learning.report.dismissed', $moderator, $report, metadata: ['report_id' => $report->id]);

            return $report;
        });
    }

    /** Is this action about a provider the person speaks for? */
    public function concerns(User $user, string $actionId): bool
    {
        $action = Action::find($actionId);

        return $action !== null && $this->contacts($action)->contains('id', $user->id);
    }

    /** One of the provider's contacts asks for a review of a restricting action (N11). */
    public function appeal(User $user, string $actionId, string $message): Appeal
    {
        return DB::transaction(function () use ($user, $actionId, $message) {
            $action = Action::whereKey($actionId)->lockForUpdate()->first();
            abort_if($action === null || ! $this->contacts($action)->contains('id', $user->id), 404);
            if (! in_array($action->action, Action::RESTRICTING, true) || $action->reversal()->exists()) {
                abort(409, 'This action can no longer be appealed.');
            }
            abort_if(Appeal::where('action_id', $action->id)->exists(), 409, 'A review of this action has already been requested.');
            $appeal = Appeal::create(['action_id' => $action->id, 'submitted_by' => $user->id, 'message' => trim($message)]);
            $this->audit->record('learning.appealed', $user, $appeal, metadata: ['appeal_id' => $appeal->id, 'action_id' => $action->id]);

            return $appeal;
        });
    }

    public function decideAppeal(User $moderator, string $appealId, string $decision, string $reason): Appeal
    {
        $appeal = DB::transaction(function () use ($moderator, $appealId, $decision, $reason) {
            $appeal = Appeal::with('action')->whereKey($appealId)->lockForUpdate()->firstOrFail();
            abort_if($appeal->status !== Appeal::PENDING, 409, 'This appeal has already been decided.');
            $action = $appeal->action;
            abort_if($action->moderator_id === $moderator->id, 403, 'You took this action, so another moderator must decide the appeal.');
            abort_if($appeal->submitted_by === $moderator->id, 403, 'You asked for this review, so another moderator must decide it.');
            $provider = Provider::find($action->provider_id);
            if ($provider !== null) {
                $this->notOwn($moderator, $provider, 'decide an appeal about');
            }
            $appeal->forceFill(['status' => $decision, 'decided_by' => $moderator->id, 'decision_reason' => trim($reason), 'decided_at' => now()])->save();
            if ($decision === Appeal::OVERTURNED) {
                $undo = Action::UNDO[$action->action];
                $this->check($undo, $action->target_id);
                $reversal = Action::create([
                    'target_type' => $action->target_type, 'target_id' => $action->target_id, 'provider_id' => $action->provider_id, 'organisation_id' => $action->organisation_id,
                    'action' => $undo, 'reason' => 'Review upheld the request: '.trim($reason), 'moderator_id' => $moderator->id, 'reverses_id' => $action->id,
                ]);
                $this->apply($moderator, $reversal);
                $this->audit->record('learning.moderated', $moderator, $reversal, metadata: ['action_id' => $reversal->id, 'action' => $undo, 'reverses' => $action->id]);
            }
            $this->audit->record('learning.appeal_decided', $moderator, $appeal, metadata: ['appeal_id' => $appeal->id, 'decision' => $decision]);

            return $appeal;
        });
        $line = $decision === Appeal::OVERTURNED
            ? 'A different moderator reviewed it and reversed the action. Reason: '.$appeal->decision_reason
            : 'A different moderator reviewed it and kept the action in place. Reason: '.$appeal->decision_reason;
        $this->tell($appeal->action, 'learning_appeal_decided', 'Your request for review has been decided',
            ['You asked YTP to review a moderation decision about '.$this->what($appeal->action).'.', $line]);

        return $appeal;
    }

    /* Lists ------------------------------------------------------------------------------------------------- */

    /** The actions about the providers this person speaks for, with their appeals. @return list<array<string, mixed>> */
    public function forPerson(User $user): array
    {
        $providerIds = $this->spokenFor($user);
        if ($providerIds === []) {
            return [];
        }

        return Action::with(['appeal', 'reversal', 'provider'])->whereIn('provider_id', $providerIds)
            ->orderByDesc('created_at')->limit(200)->get()
            ->map(fn (Action $a) => [
                'id' => $a->id, 'action' => $a->action, 'what' => $this->what($a), 'reason' => $a->reason,
                'provider' => $a->provider?->public_name, 'created_at' => $a->created_at->toIso8601ZuluString(),
                'reversed' => $a->reversal !== null,
                'appeal' => $a->appeal ? ['status' => $a->appeal->status, 'message' => $a->appeal->message, 'decision_reason' => $a->appeal->decision_reason,
                    'decided_at' => $a->appeal->decided_at?->toIso8601ZuluString()] : null,
                'can_appeal' => in_array($a->action, Action::RESTRICTING, true) && $a->reversal === null && $a->appeal === null,
            ])->all();
    }

    /** The open reports, oldest first (N16). @return list<array<string, mixed>> */
    public function queue(User $moderator): array
    {
        return Report::with(['course', 'provider'])->where('status', Report::OPEN)->orderBy('created_at')->limit(100)->get()
            ->map(fn (Report $r) => $this->reportRow($moderator, $r))->all();
    }

    /** One report with what it concerns, for a moderator. @return array<string, mixed> */
    public function show(User $moderator, string $reportId): array
    {
        $report = Report::with(['course', 'provider', 'handler:id,first_name,last_name'])->findOrFail($reportId);
        $target = match ($report->target_type) {
            'item' => $this->itemView((string) $report->target_id),
            'course' => $this->courseView($report->course),
            default => null,
        };
        $provider = $report->provider;

        return $this->reportRow($moderator, $report) + [
            'details' => $report->details,
            'handled_by' => $report->handler?->full_name,
            'handled_at' => $report->handled_at?->toIso8601ZuluString(),
            'target' => $target,
            'provider' => $provider === null ? null : [
                'id' => $provider->id, 'public_name' => $provider->public_name, 'status' => $provider->status,
                'kind' => $provider->isTrainer() ? 'trainer' : 'organisation',
            ],
            'other_open_reports' => Report::where('target_type', $report->target_type)->where('target_id', $report->target_id)
                ->where('status', Report::OPEN)->whereKeyNot($report->id)->count(),
            'history' => Action::with('moderator:id,first_name,last_name')->where('provider_id', $report->provider_id)->orderByDesc('created_at')->limit(20)->get()
                ->map(fn (Action $a) => $this->actionRow($a))->all(),
            'actions' => $this->available($report),
        ];
    }

    /** Recent actions and pending appeals, for staff. @return array<string, mixed> */
    public function staffLists(User $moderator): array
    {
        return [
            'appeals' => Appeal::with(['action.moderator:id,first_name,last_name', 'action.provider', 'submitter:id,first_name,last_name'])->where('status', Appeal::PENDING)
                ->orderBy('created_at')->limit(100)->get()->map(fn (Appeal $p) => [
                    'id' => $p->id, 'message' => $p->message, 'submitted_by' => $p->submitter?->full_name ?? 'Deleted account', 'created_at' => $p->created_at->toIso8601ZuluString(),
                    'action' => $this->actionRow($p->action),
                    'can_decide' => $this->mayDecide($moderator, $p),
                ])->all(),
            'actions' => Action::with('moderator:id,first_name,last_name')->orderByDesc('created_at')->limit(100)->get()
                ->map(fn (Action $a) => $this->actionRow($a))->all(),
        ];
    }

    /** Is the item hidden by moderation? @param list<string> $itemIds @return array<string, true> */
    public function hidden(array $itemIds): array
    {
        return Hidden::among($itemIds);
    }

    /* Effects ----------------------------------------------------------------------------------------------- */

    /** Refuse an action that can't apply to the target's current state (before anything is written). */
    private function check(string $name, string $targetId): void
    {
        match (Action::ACTIONS[$name]) {
            'item' => $this->checkItem($name, $targetId),
            'course' => $this->checkCourse($name, $targetId),
            'provider' => $this->checkProvider($name, $targetId),
        };
    }

    private function checkItem(string $name, string $itemId): void
    {
        $item = Item::find($itemId) ?? abort(404);
        $hidden = Hidden::where('item_id', $item->id)->lockForUpdate()->exists();
        if ($name === 'hide_item') {
            abort_if($item->kind === Item::QUIZ, 422, 'A quiz can\'t be hidden on its own. Suspend the course instead.');
            abort_if($hidden, 409, 'This item is already hidden.');
            $status = Version::whereKey($this->versionOf($item))->value('status');
            abort_unless(in_array($status, [Version::PUBLISHED, Version::SUPERSEDED, Version::UNPUBLISHED], true), 409, 'Only items of a published version can be hidden.');
        } else {
            abort_unless($hidden, 409, 'This item is not hidden.');
        }
    }

    private function checkCourse(string $name, string $courseId): void
    {
        $course = Course::whereKey($courseId)->lockForUpdate()->first() ?? abort(404);
        match ($name) {
            'unpublish_course' => abort_if(Version::where('course_id', $course->id)->where('status', Version::PUBLISHED)->doesntExist(), 409, 'This course isn\'t published.'),
            'republish_course' => abort_unless(($v = $course->lastPublishedVersion()) !== null && $v->status === Version::UNPUBLISHED
                && CourseReview::unpublishedByModeration($v->id), 409, 'There is no version YTP unpublished to publish again.'),
            'suspend_course' => abort_unless($course->status === Course::ACTIVE, 409, 'Only an active course can be suspended.'),
            'reinstate_course' => abort_unless($course->status === Course::SUSPENDED, 409, 'This course is not suspended.'),
        };
    }

    private function checkProvider(string $name, string $providerId): void
    {
        $provider = Provider::find($providerId) ?? abort(404);
        match ($name) {
            'warn_provider' => null,
            'suspend_provider' => abort_unless($provider->status === Provider::APPROVED, 409, 'Only an active provider can be suspended.'),
            'reinstate_provider' => abort_unless($provider->status === Provider::SUSPENDED, 409, 'This provider is not suspended.'),
        };
    }

    private function apply(User $moderator, Action $action): void
    {
        $id = $action->target_id;
        match ($action->action) {
            'warn_provider' => null,
            'suspend_provider' => $this->providers->suspend($moderator, $id, $action->reason, notify: false),
            'reinstate_provider' => $this->providers->reinstate($moderator, $id, notify: false),
            'hide_item' => Hidden::create(['item_id' => $id, 'action_id' => $action->id, 'reason' => mb_substr($action->reason, 0, 1000), 'hidden_at' => now()]),
            'restore_item' => Hidden::where('item_id', $id)->delete(),
            'unpublish_course' => VersionLog::move(Version::where('course_id', $id)->where('status', Version::PUBLISHED)->lockForUpdate()->firstOrFail(),
                Version::UNPUBLISHED, 'unpublished', $moderator, 'moderation'),
            'republish_course' => VersionLog::move(Version::whereKey(Course::findOrFail($id)->lastPublishedVersion()?->id)->lockForUpdate()->firstOrFail(),
                Version::PUBLISHED, 'republished', $moderator, 'moderation', ['published_at' => now()]),
            'suspend_course' => $this->courseStatus($id, Course::SUSPENDED),
            'reinstate_course' => $this->courseStatus($id, Course::ACTIVE),
        };
    }

    private function courseStatus(string $courseId, string $status): void
    {
        $course = Course::with('provider')->whereKey($courseId)->lockForUpdate()->firstOrFail();
        $course->forceFill(['status' => $status])->save();
        // N4: learners are told; while the provider itself is suspended they stay paused, so nothing is said.
        if ($course->provider->status !== Provider::SUSPENDED) {
            $status === Course::SUSPENDED ? $this->learners->paused($course) : $this->learners->resumed($course);
        }
    }

    /* Helpers ----------------------------------------------------------------------------------------------- */

    private function providerOf(string $type, string $targetId): Provider
    {
        $provider = match ($type) {
            'provider' => Provider::find($targetId),
            'course' => Course::find($targetId)?->provider,
            'item' => ($item = Item::find($targetId)) === null ? null
                : Course::find(Version::whereKey($this->versionOf($item))->value('course_id'))?->provider,
        };
        abort_if($provider === null, 404);

        return $provider;
    }

    private function versionOf(Item $item): ?string
    {
        return DB::table('learning_lessons')->join('learning_modules', 'learning_modules.id', '=', 'learning_lessons.module_id')
            ->where('learning_lessons.id', $item->lesson_id)->value('learning_modules.version_id');
    }

    /** N12: never one's own provider. */
    private function notOwn(User $moderator, Provider $provider, string $verb): void
    {
        abort_if($this->reports->own($moderator, $provider), 403, "This concerns your own course or organisation, so another moderator must {$verb} it.");
    }

    private function mayDecide(User $moderator, Appeal $appeal): bool
    {
        if ($appeal->action->moderator_id === $moderator->id || $appeal->submitted_by === $moderator->id) {
            return false;
        }
        $provider = $appeal->action->provider;

        return $provider === null || ! $this->reports->own($moderator, $provider);
    }

    /** Restricting actions close the open reports on their target; any action closes the report it came from. */
    private function closeReports(User $moderator, Action $action, ?string $reportId): void
    {
        $fields = ['status' => Report::ACTIONED, 'handled_by' => $moderator->id, 'handled_at' => now(), 'updated_at' => now()];
        if ($reportId !== null) {
            Report::whereKey($reportId)->where('status', Report::OPEN)->update($fields);
        }
        if (in_array($action->action, Action::RESTRICTING, true)) {
            Report::where('status', Report::OPEN)->where('target_type', $action->target_type)->where('target_id', $action->target_id)->update($fields);
        }
    }

    /** For a restoring action, the latest restricting action on the target it undoes. */
    private function reversed(string $type, string $targetId, string $name): ?string
    {
        $undone = array_keys(array_filter(Action::UNDO, fn ($undo) => $undo === $name));
        if ($undone === []) {
            return null;
        }

        return Action::where('target_type', $type)->where('target_id', $targetId)->whereIn('action', $undone)
            ->whereDoesntHave('reversal')->orderByDesc('created_at')->value('id');
    }

    /** The provider's contacts: the trainer, or the organisation's owners and learning managers. @return Collection<int, User> */
    private function contacts(Action $action): Collection
    {
        $provider = Provider::with('user')->find($action->provider_id);
        if ($provider === null) {
            return collect();
        }

        return $provider->organisation_id !== null ? $this->keys->contacts($provider->organisation_id) : collect(array_filter([$provider->user]));
    }

    /** @return list<string> the providers this person speaks for */
    private function spokenFor(User $user): array
    {
        $orgs = OrganisationMember::where('user_id', $user->id)->get()
            ->filter(fn (OrganisationMember $m) => $m->isOwner() || $this->keys->has($m, LearningKeys::MANAGER))->pluck('organisation_id');

        return Provider::where('user_id', $user->id)->orWhereIn('organisation_id', $orgs)->pluck('id')->all();
    }

    /** Plain words for what an action was about. */
    private function what(Action $action): string
    {
        return match ($action->target_type) {
            'provider' => 'your learning provider record "'.(Provider::whereKey($action->target_id)->value('public_name') ?? 'removed provider').'"',
            'course' => 'the course "'.($this->courseTitle($action->target_id) ?? 'removed course').'"',
            'item' => 'the item "'.(Item::whereKey($action->target_id)->value('title') ?? 'removed item').'"',
        };
    }

    private function courseTitle(string $courseId): ?string
    {
        return Version::where('course_id', $courseId)->orderByDesc('version_no')->value('title');
    }

    private function notify(Action $action): void
    {
        $lines = match ($action->action) {
            'warn_provider' => ['YTP has sent you a warning about '.$this->what($action).'.'],
            'suspend_provider' => ['YTP has suspended '.$this->what($action).'. Its courses are paused for learners and can\'t be changed until it is reinstated.'],
            'reinstate_provider' => ['YTP has reinstated '.$this->what($action).'. Its courses are open again.'],
            'hide_item' => ['YTP has hidden '.$this->what($action).' in '.$this->itemCourse($action).'. Learners see that it was hidden and can still carry on. Remove or replace it in a new version.'],
            'restore_item' => ['YTP has restored '.$this->what($action).'. Learners can open it again.'],
            'unpublish_course' => ['YTP has unpublished '.$this->what($action).'. Nobody new can enrol; enrolled learners carry on. To publish it again, send a new version for review.'],
            'republish_course' => ['YTP has published '.$this->what($action).' again.'],
            'suspend_course' => ['YTP has suspended '.$this->what($action).'. It is off the catalogue, its learners are paused, and it can\'t be changed until it is reinstated.'],
            'reinstate_course' => ['YTP has reinstated '.$this->what($action).'. It is back in the catalogue and its learners can carry on.'],
        };
        $lines[] = 'Reason: '.$action->reason;
        if (in_array($action->action, Action::RESTRICTING, true)) {
            $lines[] = 'If you think this is wrong, you can ask once for a review from "Moderation notices" in YTP. A different moderator will decide.';
        }
        $this->tell($action, 'learning_moderation', 'A YTP moderation decision about '.$this->what($action), $lines);
    }

    private function itemCourse(Action $action): string
    {
        $item = Item::find($action->target_id);
        $title = $item === null ? null : Version::whereKey($this->versionOf($item))->first(['title', 'version_no']);

        return $title === null ? 'a course' : '"'.$title->title.'" (version '.$title->version_no.')';
    }

    /** @param list<string> $lines */
    private function tell(Action $action, string $kind, string $subject, array $lines): void
    {
        $provider = Provider::with('user')->find($action->provider_id);
        if ($provider === null) {
            return;
        }
        if ($provider->organisation_id !== null) {
            Notification::send($this->keys->contacts($provider->organisation_id), new OpportunityNotice(
                $kind, 'employer', $subject, $lines, "/app/employer/organisations/{$provider->organisation_id}/learning/moderation",
            ));
        } elseif ($provider->user !== null) {
            Notification::send($provider->user, new OpportunityNotice($kind, 'learning', $subject, $lines, '/app/partner/moderation'));
        }
    }

    /** @return array<string, mixed> */
    private function reportRow(User $moderator, Report $r): array
    {
        return [
            'id' => $r->id, 'target_type' => $r->target_type, 'target_id' => $r->target_id, 'reason' => $r->reason,
            'reason_label' => Report::REASONS[$r->reason] ?? $r->reason, 'status' => $r->status,
            'course' => $r->course_id === null ? null : ['id' => $r->course_id, 'title' => $this->courseTitle($r->course_id), 'slug' => $r->course?->slug, 'status' => $r->course?->status],
            'provider_name' => $r->provider?->public_name,
            'own' => $r->provider !== null && $this->reports->own($moderator, $r->provider),
            'created_at' => $r->created_at->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    private function actionRow(Action $a): array
    {
        return [
            'id' => $a->id, 'action' => $a->action, 'label' => Action::LABELS[$a->action], 'what' => $this->what($a), 'reason' => $a->reason,
            'target_type' => $a->target_type, 'target_id' => $a->target_id,
            'moderator' => $a->moderator?->full_name ?? 'Deleted account', 'created_at' => $a->created_at->toIso8601ZuluString(),
        ];
    }

    /** What a moderator sees of a reported item: its content, as a reviewer would (design §5). @return ?array<string, mixed> */
    private function itemView(string $itemId): ?array
    {
        $item = Item::with('videoHost')->find($itemId);
        if ($item === null) {
            return null;
        }
        $versionId = $this->versionOf($item);
        $version = Version::find($versionId);

        return [
            'kind' => 'item', 'id' => $item->id, 'item_kind' => $item->kind, 'title' => $item->title, 'body' => $item->body,
            'url' => $item->url, 'summary' => $item->summary, 'document_id' => $item->document_id, 'file_mode' => $item->file_mode,
            'version_id' => $versionId, 'version_no' => $version?->version_no, 'version_status' => $version?->status,
            'hidden' => Hidden::where('item_id', $item->id)->exists(),
        ];
    }

    /** @return ?array<string, mixed> */
    private function courseView(?Course $course): ?array
    {
        if ($course === null) {
            return null;
        }
        $published = $course->publishedVersion();
        $last = $course->lastPublishedVersion();

        return [
            'kind' => 'course', 'id' => $course->id, 'slug' => $course->slug, 'status' => $course->status,
            'title' => $this->courseTitle($course->id), 'published_version' => $published?->version_no,
            'unpublished_by_ytp' => $last !== null && $last->status === Version::UNPUBLISHED && CourseReview::unpublishedByModeration($last->id),
        ];
    }

    /** The actions that fit the report's target now. @return list<string> */
    private function available(Report $report): array
    {
        $provider = $report->provider;
        $list = [];
        if ($report->target_type === 'item' && ($item = Item::find($report->target_id)) !== null && $item->kind !== Item::QUIZ) {
            $list[] = Hidden::where('item_id', $item->id)->exists() ? 'restore_item' : 'hide_item';
        }
        if (($course = $report->course) !== null) {
            if (Version::where('course_id', $course->id)->where('status', Version::PUBLISHED)->exists()) {
                $list[] = 'unpublish_course';
            } elseif (($v = $course->lastPublishedVersion()) !== null && $v->status === Version::UNPUBLISHED && CourseReview::unpublishedByModeration($v->id)) {
                $list[] = 'republish_course';
            }
            $list[] = $course->status === Course::SUSPENDED ? 'reinstate_course' : 'suspend_course';
        }
        if ($provider !== null) {
            $list[] = 'warn_provider';
            if ($provider->status === Provider::APPROVED) {
                $list[] = 'suspend_provider';
            } elseif ($provider->status === Provider::SUSPENDED) {
                $list[] = 'reinstate_provider';
            }
        }

        return $list;
    }
}
