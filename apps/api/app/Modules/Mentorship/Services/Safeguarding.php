<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipActionItem;
use App\Modules\Mentorship\Models\MentorshipAgendaItem;
use App\Modules\Mentorship\Models\MentorshipAgreement;
use App\Modules\Mentorship\Models\MentorshipGoal;
use App\Modules\Mentorship\Models\MentorshipMaterial;
use App\Modules\Mentorship\Models\MentorshipMessage;
use App\Modules\Mentorship\Models\MentorshipMilestone;
use App\Modules\Mentorship\Models\MentorshipModerationAction as Action;
use App\Modules\Mentorship\Models\MentorshipProgramme;
use App\Modules\Mentorship\Models\MentorshipProgrammeAnnouncement;
use App\Modules\Mentorship\Models\MentorshipReflection;
use App\Modules\Mentorship\Models\MentorshipReport as Report;
use App\Modules\Mentorship\Models\MentorshipSafeguardingView as View;
use App\Modules\Mentorship\Models\MentorshipSession;
use App\Modules\Mentorship\Models\MentorshipSharedNote;
use Illuminate\Support\Facades\DB;

/**
 * The safeguarding queue (M7.9a, T4, T6, D-199). Holders of `mentorship.safeguarding` or `mentorship.moderate`
 * see the queue and each report, with the reporter (recorded for misuse checks). Only `mentorship.safeguarding`
 * opens the content of a reported mentorship, section by section, while the report is open; each opening writes
 * an access record and an audit entry. Private notes are never a section and are never read here (H30); the
 * reflections section shows only those the mentee shared.
 */
class Safeguarding
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return list<array<string, mixed>> */
    public function queue(string $status): array
    {
        return Report::with(['reporter:id,first_name,last_name', 'subject:id,first_name,last_name'])->where('status', $status)
            ->orderBy($status === Report::OPEN ? 'created_at' : 'handled_at', $status === Report::OPEN ? 'asc' : 'desc')->limit(200)->get()
            ->map(fn (Report $r) => $this->summary($r))->all();
    }

    /** One report, for staff. Opening it is audited. @return array<string, mixed> */
    public function show(User $staff, string $reportId): array
    {
        $report = Report::with(['reporter:id,first_name,last_name', 'subject:id,first_name,last_name'])->findOrFail($reportId);
        $this->audit->record('mentorship.safeguarding.report_viewed', $staff, $report, metadata: ['report_id' => $report->id]);
        $canRead = $staff->hasPermission('mentorship.safeguarding') && $report->isOpen() && $report->mentorship_id !== null;

        return $this->summary($report) + [
            'details' => $report->details,
            'target' => $this->target($report),
            'mentorship' => $this->mentorshipSummary($report->mentorship_id),
            'sections' => $canRead ? View::SECTIONS : [],
            'actions' => $this->actionsAbout($report),
            'other_reports' => Report::where('id', '<>', $report->id)
                ->where(fn ($q) => $q->where(fn ($t) => $t->where('target_type', $report->target_type)->where('target_id', $report->target_id))
                    ->when($report->subject_id, fn ($s) => $s->orWhere('subject_id', $report->subject_id)))
                ->count(),
        ];
    }

    /**
     * One section of the reported mentorship (T6). Only while the report is open, only with
     * `mentorship.safeguarding`; each opening is recorded.
     *
     * @return list<array<string, mixed>>|array<string, mixed>
     */
    public function section(User $officer, string $reportId, string $section): array
    {
        abort_unless($officer->hasPermission('mentorship.safeguarding') && in_array($section, View::SECTIONS, true), 404);
        $report = Report::findOrFail($reportId);
        abort_if(! $report->isOpen() || $report->mentorship_id === null, 404);
        $mentorship = Mentorship::findOrFail($report->mentorship_id);

        DB::transaction(function () use ($officer, $report, $section) {
            View::create(['report_id' => $report->id, 'viewer_id' => $officer->id, 'section' => $section, 'viewed_at' => now()]);
            $this->audit->record('mentorship.safeguarding.section_viewed', $officer, $report, metadata: ['report_id' => $report->id, 'section' => $section]);
        });

        return match ($section) {
            'messages' => $this->messages($mentorship),
            'agreement' => $this->agreement($mentorship),
            'milestones' => $this->milestones($mentorship),
            'sessions' => $this->sessions($mentorship),
            'shared_notes' => $this->sharedNotes($mentorship),
            'action_items' => $this->actionItems($mentorship),
            'reflections' => $this->reflections($mentorship),
        };
    }

    /** Who opened which section of a report, newest first. @return list<array<string, mixed>> */
    public function views(string $reportId): array
    {
        return View::where('report_id', $reportId)->orderByDesc('id')->limit(200)->get()
            ->map(fn (View $v) => ['section' => $v->section, 'viewer' => User::whereKey($v->viewer_id)->first()?->full_name ?? 'Deleted account', 'viewed_at' => $v->viewed_at->toIso8601ZuluString()])
            ->all();
    }

    /** Closes the open report without action. Access to the mentorship ends with it. */
    public function dismiss(User $moderator, string $reportId): Report
    {
        return DB::transaction(function () use ($moderator, $reportId) {
            $report = Report::whereKey($reportId)->lockForUpdate()->firstOrFail();
            abort_if(! $report->isOpen(), 409, 'This report is already closed.');
            $report->forceFill(['status' => Report::DISMISSED, 'handled_by' => $moderator->id, 'handled_at' => now()])->save();
            $this->audit->record('mentorship.report.dismissed', $moderator, $report, metadata: ['report_id' => $report->id]);

            return $report;
        });
    }

    /* Presenting ---------------------------------------------------------------------------------- */

    /** @return array<string, mixed> */
    private function summary(Report $r): array
    {
        return [
            'id' => $r->id, 'status' => $r->status, 'automatic' => $r->automatic, 'target_type' => $r->target_type, 'target_id' => $r->target_id,
            'reason' => $r->reason, 'reporter' => $r->automatic ? 'YTP (automatic)' : ($r->reporter?->full_name ?? 'Deleted account'),
            'subject' => $r->subject?->full_name, 'subject_id' => $r->subject_id, 'mentorship_id' => $r->mentorship_id,
            'programme_id' => $r->programme_id, 'organisation_id' => $r->organisation_id,
            'created_at' => $r->created_at->toIso8601ZuluString(), 'handled_at' => $r->handled_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * What the report is about, as a moderator needs to judge it. A message or an announcement is relationship or
     * programme content: its text is shown only in the messages section to safeguarding officers.
     *
     * @return array<string, mixed>
     */
    private function target(Report $report): array
    {
        return match ($report->target_type) {
            'mentor_profile' => ($p = MentorProfile::find($report->target_id)) ? ['label' => 'Mentor profile', 'headline' => $p->headline, 'bio' => $p->bio, 'status' => $p->status] : ['label' => 'Mentor profile (removed)'],
            'material' => ($m = MentorshipMaterial::find($report->target_id)) ? ['label' => 'Material', 'title' => $m->title, 'description' => $m->description, 'kind' => $m->kind, 'hidden' => $m->isHidden(),
                'from_organisation' => $m->owner_organisation_id !== null] : ['label' => 'Material (deleted)'],
            'programme' => ($g = MentorshipProgramme::find($report->target_id)) ? ['label' => 'Programme', 'title' => $g->title, 'summary' => $g->summary, 'status' => $g->status,
                'hidden' => $g->moderation_hidden_at !== null] : ['label' => 'Programme (deleted)'],
            'session' => ($s = MentorshipSession::find($report->target_id)) ? ['label' => 'Session', 'title' => $s->title, 'starts_at' => $s->starts_at->toIso8601ZuluString(), 'status' => $s->status] : ['label' => 'Session (deleted)'],
            'message' => ['label' => 'Message', 'sent_at' => MentorshipMessage::whereKey($report->target_id)->first()?->sent_at?->toIso8601ZuluString()],
            'announcement' => ['label' => 'Programme announcement', 'posted_at' => MentorshipProgrammeAnnouncement::whereKey($report->target_id)->first()?->posted_at?->toIso8601ZuluString()],
            default => ['label' => 'Mentorship'],
        };
    }

    /** States only: who, since when and how it stands. @return ?array<string, mixed> */
    private function mentorshipSummary(?string $id): ?array
    {
        $m = $id ? Mentorship::with(['mentor:id,first_name,last_name', 'mentee:id,first_name,last_name', 'organisation:id,name', 'programme:id,title'])->find($id) : null;

        return $m === null ? null : [
            'id' => $m->id, 'status' => $m->status, 'mentor' => $m->mentor?->full_name ?? 'Deleted account', 'mentee' => $m->mentee?->full_name ?? 'Deleted account',
            'organisation' => $m->organisation?->name, 'programme' => $m->programme?->title,
            'started_at' => $m->started_at->toIso8601ZuluString(), 'ended_at' => $m->ended_at?->toIso8601ZuluString(),
        ];
    }

    /** Earlier moderation of the same target or person. @return list<array<string, mixed>> */
    private function actionsAbout(Report $report): array
    {
        return Action::with('moderator:id,first_name,last_name')
            ->where(fn ($q) => $q->where('target_id', $report->target_id)->when($report->subject_id, fn ($s) => $s->orWhere('subject_id', $report->subject_id))
                ->when($report->mentorship_id, fn ($s) => $s->orWhere('target_id', $report->mentorship_id)))
            ->orderByDesc('created_at')->limit(50)->get()
            ->map(fn (Action $a) => ['id' => $a->id, 'action' => $a->action, 'reason' => $a->reason, 'moderator' => $a->moderator?->full_name ?? 'Deleted account',
                'created_at' => $a->created_at->toIso8601ZuluString()])->all();
    }

    private function name(?string $userId): string
    {
        return $userId ? (User::whereKey($userId)->first()?->full_name ?? 'Deleted account') : 'Deleted account';
    }

    /** Every message, withdrawn ones with their text (kept for this purpose, Q8). */
    private function messages(Mentorship $m): array
    {
        return MentorshipMessage::where('mentorship_id', $m->id)->orderBy('sent_at')->orderBy('id')->limit(2000)->get()
            ->map(fn (MentorshipMessage $x) => ['id' => $x->id, 'sender' => $this->name($x->sender_id), 'body' => $x->body,
                'sent_at' => $x->sent_at->toIso8601ZuluString(), 'withdrawn_at' => $x->withdrawn_at?->toIso8601ZuluString()])->all();
    }

    private function agreement(Mentorship $m): array
    {
        return [
            'agreements' => MentorshipAgreement::where('mentorship_id', $m->id)->orderBy('version')->get()
                ->map(fn (MentorshipAgreement $a) => ['version' => $a->version, 'status' => $a->status, 'frequency' => $a->frequency, 'communication' => $a->communication,
                    'expected_months' => $a->expected_months, 'ground_rules' => $a->ground_rules, 'goals' => $a->goals])->all(),
            'goals' => MentorshipGoal::where('mentorship_id', $m->id)->orderBy('position')->get(['title', 'description', 'status'])->all(),
        ];
    }

    private function milestones(Mentorship $m): array
    {
        return MentorshipMilestone::where('mentorship_id', $m->id)->orderBy('position')->get()
            ->map(fn (MentorshipMilestone $x) => ['title' => $x->title, 'done_means' => $x->done_means, 'status' => $x->status, 'due_on' => $x->due_on?->toDateString()])->all();
    }

    /** Sessions with their agendas; never the meeting link. */
    private function sessions(Mentorship $m): array
    {
        return MentorshipSession::where('mentorship_id', $m->id)->orderBy('starts_at')->limit(500)->get()
            ->map(fn (MentorshipSession $s) => ['id' => $s->id, 'title' => $s->title, 'objectives' => $s->objectives, 'starts_at' => $s->starts_at->toIso8601ZuluString(),
                'status' => $s->status, 'cancel_reason' => $s->cancel_reason, 'dispute_note' => $s->dispute_note,
                'agenda' => MentorshipAgendaItem::where('session_id', $s->id)->orderBy('position')->get()->map(fn ($i) => ['author' => $this->name($i->author_id), 'text' => $i->text])->all()])
            ->all();
    }

    private function sharedNotes(Mentorship $m): array
    {
        return MentorshipSharedNote::whereIn('session_id', MentorshipSession::where('mentorship_id', $m->id)->select('id'))->orderBy('created_at')->get()
            ->map(fn (MentorshipSharedNote $n) => ['session_id' => $n->session_id, 'author' => $this->name($n->author_id), 'body' => $n->body, 'version' => $n->version,
                'created_at' => $n->created_at?->toIso8601ZuluString()])->all();
    }

    private function actionItems(Mentorship $m): array
    {
        return MentorshipActionItem::where('mentorship_id', $m->id)->orderBy('created_at')->get()
            ->map(fn (MentorshipActionItem $a) => ['title' => $a->title, 'owner' => $a->owner, 'due_on' => $a->due_on?->toDateString(), 'done' => $a->done_at !== null])->all();
    }

    /** Only reflections the mentee shared, as the mentor would see them. */
    private function reflections(Mentorship $m): array
    {
        return MentorshipReflection::where('mentorship_id', $m->id)->where('shared', true)->orderBy('created_at')->get()
            ->map(fn (MentorshipReflection $r) => ['body' => $r->body, 'shared_at' => $r->shared_at?->toIso8601ZuluString()])->all();
    }
}
