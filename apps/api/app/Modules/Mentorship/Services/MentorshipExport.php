<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipActionItem;
use App\Modules\Mentorship\Models\MentorshipAgendaItem;
use App\Modules\Mentorship\Models\MentorshipAgreement;
use App\Modules\Mentorship\Models\MentorshipBlock;
use App\Modules\Mentorship\Models\MentorshipGoal;
use App\Modules\Mentorship\Models\MentorshipMaterial;
use App\Modules\Mentorship\Models\MentorshipMaterialProgress;
use App\Modules\Mentorship\Models\MentorshipMaterialShare;
use App\Modules\Mentorship\Models\MentorshipMaterialVersion;
use App\Modules\Mentorship\Models\MentorshipMessage;
use App\Modules\Mentorship\Models\MentorshipMilestone;
use App\Modules\Mentorship\Models\MentorshipMilestoneEvidence;
use App\Modules\Mentorship\Models\MentorshipModule;
use App\Modules\Mentorship\Models\MentorshipModuleAssignment;
use App\Modules\Mentorship\Models\MentorshipModuleItem;
use App\Modules\Mentorship\Models\MentorshipModuleItemProgress;
use App\Modules\Mentorship\Models\MentorshipNoticePreference;
use App\Modules\Mentorship\Models\MentorshipPrivateNote;
use App\Modules\Mentorship\Models\MentorshipProfileView;
use App\Modules\Mentorship\Models\MentorshipProgramme;
use App\Modules\Mentorship\Models\MentorshipProgrammeAnnouncement;
use App\Modules\Mentorship\Models\MentorshipProgrammeApplication;
use App\Modules\Mentorship\Models\MentorshipProgrammeContribution;
use App\Modules\Mentorship\Models\MentorshipProgrammeMember;
use App\Modules\Mentorship\Models\MentorshipProgrammeMentor;
use App\Modules\Mentorship\Models\MentorshipProgrammeMilestoneTemplate;
use App\Modules\Mentorship\Models\MentorshipReflection;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\MentorshipSession;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant;
use App\Modules\Mentorship\Models\MentorshipSharedNote;
use App\Modules\Mentorship\Models\MentorTopic;

/**
 * The person's M7.4 records for the data download (M7_4_PLAN §4.4, M7_1_DESIGN §7): requests sent and
 * received, mentorships, openings of the profile they shared, and blocks they made. Never blocks made
 * against them (K5), and never the name of a mentor an organisation offered their request to before it
 * was accepted.
 */
class MentorshipExport
{
    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $request = fn (MentorshipRequest $r) => [
            'status' => RequestPresenter::shownStatus($r), 'objectives' => $r->objectives, 'message' => $r->message, 'background' => $r->background,
            'frequency' => $r->frequency, 'duration_months' => $r->duration_months, 'share_talent_profile' => $r->share_talent_profile,
            'topics' => $r->topics->map(fn (MentorTopic $t) => $t->name)->all(),
            'sent_at' => $r->created_at->toIso8601ZuluString(), 'responded_at' => $r->responded_at?->toIso8601ZuluString(),
            'decline_message' => $r->decline_message,
        ];

        return [
            'requests_sent' => MentorshipRequest::with(['mentor:id,first_name,last_name', 'organisation:id,name', 'topics'])->where('mentee_id', $user->id)
                ->orderBy('created_at')->get()->map(fn (MentorshipRequest $r) => [
                    'to' => $r->toOrganisation() ? $r->organisation?->name : ($r->mentor?->full_name ?? 'Deleted account'),
                ] + $request($r))->all(),
            'requests_received' => MentorshipRequest::with(['mentee:id,first_name,last_name', 'organisation:id,name', 'topics'])
                ->where(fn ($q) => $q->where('mentor_id', $user->id)->orWhere('offered_mentor_id', $user->id))
                ->orderBy('created_at')->get()->map(fn (MentorshipRequest $r) => [
                    'from' => $r->mentee?->full_name, 'through_organisation' => $r->organisation?->name,
                ] + $request($r))->all(),
            'mentorships' => Mentorship::with(['mentor:id,first_name,last_name', 'mentee:id,first_name,last_name', 'organisation:id,name'])
                ->where(fn ($q) => $q->where('mentor_id', $user->id)->orWhere('mentee_id', $user->id))->orderBy('started_at')->get()
                ->map(fn (Mentorship $m) => [
                    'role' => $m->mentor_id === $user->id ? 'mentor' : 'mentee',
                    'with' => ($m->mentor_id === $user->id ? $m->mentee : $m->mentor)?->full_name ?? 'Deleted account',
                    'organisation' => $m->organisation?->name, 'programme' => $m->programme_id ? MentorshipProgramme::whereKey($m->programme_id)->value('title') : null, 'status' => $m->status,
                    'started_at' => $m->started_at->toIso8601ZuluString(), 'ended_at' => $m->ended_at?->toIso8601ZuluString(),
                    'end_note' => $m->end_note,
                    // M7.5a (D-161): agreement versions, goals, milestones and sessions; never a meeting link.
                    'agreements' => MentorshipAgreement::where('mentorship_id', $m->id)->orderBy('version')->get()->map(fn (MentorshipAgreement $a) => [
                        'version' => $a->version, 'status' => $a->status, 'frequency' => $a->frequency, 'communication' => $a->communication,
                        'expected_months' => $a->expected_months, 'ground_rules' => $a->ground_rules, 'goals' => $a->goals,
                        'change_request' => $a->change_request, 'proposed_at' => $a->created_at->toIso8601ZuluString(),
                    ])->all(),
                    'goals' => MentorshipGoal::with('milestones')->where('mentorship_id', $m->id)->orderBy('position')->get()->map(fn (MentorshipGoal $g) => [
                        'title' => $g->title, 'description' => $g->description, 'status' => $g->status,
                        'milestones' => $g->milestones->map(fn (MentorshipMilestone $ms) => [
                            'title' => $ms->title, 'done_means' => $ms->done_means, 'due_on' => $ms->due_on?->toDateString(), 'status' => $ms->status,
                            'done_note' => $ms->done_note, 'confirmed_at' => $ms->confirmed_at?->toIso8601ZuluString(), 'drop_reason' => $ms->drop_reason,
                        ])->all(),
                    ])->all(),
                    'sessions' => MentorshipSession::where('mentorship_id', $m->id)->orderBy('starts_at')->get()->map(fn (MentorshipSession $s) => [
                        'title' => $s->title, 'objectives' => $s->objectives, 'starts_at' => $s->starts_at->toIso8601ZuluString(),
                        'duration_minutes' => $s->duration_minutes, 'status' => $s->status, 'cancel_kind' => $s->cancel_kind,
                        'cancel_reason' => $s->cancel_kind === 'mentorship_ended' ? null : $s->cancel_reason, 'dispute_note' => $s->dispute_note,
                    ])->all(),
                    // M7.5b (D-161): action items, and the person's own reflections (a mentee) — never the other person's unshared ones.
                    'action_items' => MentorshipActionItem::where('mentorship_id', $m->id)->orderBy('created_at')->get()->map(fn (MentorshipActionItem $a) => [
                        'title' => $a->title, 'owner' => $a->owner, 'due_on' => $a->due_on?->toDateString(), 'done_at' => $a->done_at?->toIso8601ZuluString(),
                    ])->all(),
                    'reflections' => MentorshipReflection::where('mentorship_id', $m->id)->where('mentee_id', $user->id)->orderBy('created_at')->get()
                        ->map(fn (MentorshipReflection $r) => ['body' => $r->body, 'shared' => $r->shared, 'written_at' => $r->created_at->toIso8601ZuluString()])->all(),
                    // M7.8b (Q15): the person's own messages in this mentorship, withdrawn ones included.
                    'messages_sent' => MentorshipMessage::where('mentorship_id', $m->id)->where('sender_id', $user->id)->orderBy('sent_at')->get()
                        ->map(fn (MentorshipMessage $x) => ['body' => $x->body, 'sent_at' => $x->sent_at->toIso8601ZuluString(), 'withdrawn_at' => $x->withdrawn_at?->toIso8601ZuluString()])->all(),
                    // M7.6a (D-170): shares in this mentorship with opened and done, and the person's own milestone evidence.
                    'materials_shared' => MentorshipMaterialShare::with('material')->where('mentorship_id', $m->id)->orderBy('shared_at')->get()
                        ->map(function (MentorshipMaterialShare $s) {
                            $p = MentorshipMaterialProgress::where('share_id', $s->id)->first();

                            return [
                                'title' => $s->material?->title, 'shared_at' => $s->shared_at->toIso8601ZuluString(),
                                'ended_at' => $s->withdrawn_at?->toIso8601ZuluString(), 'ended_because' => $s->withdraw_kind,
                                'first_opened_at' => $p?->first_opened_at?->toIso8601ZuluString(), 'done_at' => $p?->done_at?->toIso8601ZuluString(),
                            ];
                        })->all(),
                    'milestone_evidence_added' => MentorshipMilestoneEvidence::where('added_by', $user->id)
                        ->whereIn('milestone_id', MentorshipMilestone::where('mentorship_id', $m->id)->select('id'))->orderBy('created_at')->get()
                        ->map(fn (MentorshipMilestoneEvidence $e) => [
                            'milestone_id' => $e->milestone_id, 'label' => $e->label, 'kind' => $e->url !== null ? 'link' : 'file', 'url' => $e->url,
                            'added_at' => $e->created_at->toIso8601ZuluString(), 'removed_at' => $e->removed_at?->toIso8601ZuluString(),
                        ])->all(),
                    // M7.6b (D-170): modules assigned in this mentorship and the person's own progress and answers.
                    'modules_assigned' => MentorshipModuleAssignment::with('module')->where('mentorship_id', $m->id)->orderBy('assigned_at')->get()
                        ->map(fn (MentorshipModuleAssignment $a) => [
                            'title' => $a->module?->title, 'assigned_at' => $a->assigned_at->toIso8601ZuluString(),
                            'ended_at' => $a->withdrawn_at?->toIso8601ZuluString(), 'ended_because' => $a->withdraw_kind,
                            'my_progress' => MentorshipModuleItemProgress::where('assignment_id', $a->id)->where('mentee_id', $user->id)->get()
                                ->map(fn (MentorshipModuleItemProgress $p) => [
                                    'item' => MentorshipModuleItem::whereKey($p->item_id)->value('title'),
                                    'done_at' => $p->done_at?->toIso8601ZuluString(), 'answer' => $p->answer, 'answer_shared' => $p->answer_shared,
                                ])->values()->all(),
                        ])->all(),
                ])->all(),
            // M7.6a (D-170): the person's own library (details and versions, not file contents).
            'library' => MentorshipMaterial::where('owner_user_id', $user->id)->orderBy('created_at')->get()->map(fn (MentorshipMaterial $mat) => [
                'title' => $mat->title, 'description' => $mat->description, 'kind' => $mat->kind, 'usage' => $mat->usage, 'licence' => $mat->licence,
                'status' => $mat->status, 'created_at' => $mat->created_at->toIso8601ZuluString(),
                'versions' => MentorshipMaterialVersion::with('document')->where('material_id', $mat->id)->orderBy('version')->get()
                    ->map(fn (MentorshipMaterialVersion $v) => [
                        'version' => $v->version, 'url' => $v->url, 'file_name' => $v->document?->original_name, 'note' => $v->note,
                        'created_at' => $v->created_at?->toIso8601ZuluString(),
                    ])->all(),
            ])->all(),
            // M7.6b (D-170): the person's own modules and their items.
            'modules' => MentorshipModule::where('owner_user_id', $user->id)->orderBy('created_at')->get()->map(fn (MentorshipModule $mod) => [
                'title' => $mod->title, 'description' => $mod->description, 'objectives' => $mod->objectives, 'estimated_minutes' => $mod->estimated_minutes,
                'status' => $mod->status, 'revision' => $mod->revision, 'created_at' => $mod->created_at->toIso8601ZuluString(),
                'items' => MentorshipModuleItem::where('module_id', $mod->id)->orderBy('position')->get()->map(fn (MentorshipModuleItem $i) => [
                    'kind' => $i->kind, 'title' => $i->title, 'body' => $i->body, 'required' => $i->required, 'archived_at' => $i->archived_at?->toIso8601ZuluString(),
                ])->all(),
            ])->all(),
            // M7.7a (D-179): the person's programme applications and participation, the programmes they mentor
            // in, and the programmes they created as a manager (the organisation's records, without applicants).
            'programme_applications' => MentorshipProgrammeApplication::with('programme.organisation:id,name')->where('applicant_id', $user->id)->orderBy('created_at')->get()
                ->map(fn (MentorshipProgrammeApplication $a) => [
                    'programme' => $a->programme?->title, 'organisation' => $a->programme?->organisation?->name, 'statement' => $a->statement,
                    'share_talent_profile' => $a->share_talent_profile, 'status' => $a->status, 'decision_message' => $a->decision_message,
                    'applied_at' => $a->created_at->toIso8601ZuluString(), 'decided_at' => $a->decided_at?->toIso8601ZuluString(),
                    'confirmed_at' => $a->confirmed_at?->toIso8601ZuluString(),
                    'participation' => MentorshipProgrammeMember::where('application_id', $a->id)->get(['status', 'joined_at', 'ended_at', 'removal_reason'])
                        ->map(fn (MentorshipProgrammeMember $p) => ['status' => $p->status === MentorshipProgrammeMember::OFFERED ? MentorshipProgrammeMember::WAITING : $p->status,
                            'joined_at' => $p->joined_at->toIso8601ZuluString(), 'ended_at' => $p->ended_at?->toIso8601ZuluString(), 'removal_reason' => $p->removal_reason])->all(),
                ])->all(),
            'programmes_mentored' => MentorshipProgrammeMentor::with('programme.organisation:id,name')->where('user_id', $user->id)->orderBy('invited_at')->get()
                ->map(fn (MentorshipProgrammeMentor $r) => [
                    'programme' => $r->programme?->title, 'organisation' => $r->programme?->organisation?->name, 'status' => $r->status,
                    'invited_at' => $r->invited_at->toIso8601ZuluString(), 'ended_at' => $r->ended_at?->toIso8601ZuluString(), 'end_reason' => $r->end_reason,
                ])->all(),
            'programmes_created' => MentorshipProgramme::with('organisation:id,name')->where('created_by', $user->id)->orderBy('created_at')->get()
                ->map(fn (MentorshipProgramme $p) => ['title' => $p->title, 'organisation' => $p->organisation?->name, 'status' => $p->status,
                    'created_at' => $p->created_at->toIso8601ZuluString()])->all(),
            // M7.7b (D-179): programme sessions the person was invited to or organised (never the link), the suggested
            // milestones they wrote as a manager, and the links they offered for a supporting organisation.
            'programme_sessions' => MentorshipSession::where('kind', MentorshipSession::PROGRAMME)
                ->whereIn('id', MentorshipSessionParticipant::where('user_id', $user->id)->select('session_id'))->orderBy('starts_at')->get()
                ->map(fn (MentorshipSession $s) => ['programme' => MentorshipProgramme::whereKey($s->programme_id)->value('title'), 'title' => $s->title,
                    'starts_at' => $s->starts_at->toIso8601ZuluString(), 'status' => $s->status, 'organised_by_you' => $s->organiser_id === $user->id,
                    'your_response' => MentorshipSessionParticipant::where('session_id', $s->id)->where('user_id', $user->id)->value('response')])->all(),
            'programme_milestone_templates' => MentorshipProgrammeMilestoneTemplate::where('created_by', $user->id)->orderBy('created_at')->get()
                ->map(fn (MentorshipProgrammeMilestoneTemplate $t) => ['programme' => MentorshipProgramme::whereKey($t->programme_id)->value('title'), 'title' => $t->title,
                    'done_means' => $t->done_means, 'suggested_week' => $t->suggested_week, 'archived_at' => $t->archived_at?->toIso8601ZuluString()])->all(),
            'programme_contributions' => MentorshipProgrammeContribution::with('organisation:id,name')->where('submitted_by', $user->id)->orderBy('created_at')->get()
                ->map(fn (MentorshipProgrammeContribution $c) => ['programme' => MentorshipProgramme::whereKey($c->programme_id)->value('title'),
                    'for_organisation' => $c->organisation?->name, 'title' => $c->title, 'url' => $c->url, 'status' => $c->status,
                    'submitted_at' => $c->created_at->toIso8601ZuluString()])->all(),
            'shared_profile_views' => MentorshipProfileView::with(['viewer:id,first_name,last_name', 'organisation:id,name'])
                ->where(fn ($q) => $q->whereIn('mentorship_request_id', MentorshipRequest::where('mentee_id', $user->id)->select('id'))
                    ->orWhereIn('programme_application_id', MentorshipProgrammeApplication::where('applicant_id', $user->id)->select('id')))->orderBy('viewed_at')->get()
                ->map(fn (MentorshipProfileView $v) => app(RequestPresenter::class)->view($v))->all(),
            // M7.5b (D-161): agenda items and shared notes the person wrote, and their own private notes (H30: the author only).
            'agenda_items' => MentorshipAgendaItem::where('author_id', $user->id)->orderBy('created_at')->get()
                ->map(fn (MentorshipAgendaItem $i) => ['session_id' => $i->session_id, 'text' => $i->text, 'done' => $i->done])->all(),
            'shared_notes' => MentorshipSharedNote::where('author_id', $user->id)->orderBy('created_at')->get()
                ->map(fn (MentorshipSharedNote $n) => ['session_id' => $n->session_id, 'body' => $n->body, 'version' => $n->version, 'updated_at' => $n->updated_at->toIso8601ZuluString()])->all(),
            // M7.8a: which mentorship email groups the person turned off.
            'notice_preferences' => MentorshipNoticePreference::where('user_id', $user->id)->orderBy('notice_group')->get(['notice_group', 'email', 'updated_at'])
                ->map(fn (MentorshipNoticePreference $p) => ['group' => $p->notice_group, 'email' => $p->email, 'updated_at' => $p->updated_at?->toIso8601ZuluString()])->values()->all(),
            'private_notes' => MentorshipPrivateNote::where('author_id', $user->id)->orderBy('created_at')->get()
                ->map(fn (MentorshipPrivateNote $n) => ['mentorship_id' => $n->mentorship_id, 'session_id' => $n->session_id, 'body' => $n->body, 'written_at' => $n->created_at->toIso8601ZuluString()])->all(),
            // M7.8b (Q15): announcements the person posted as a manager, and those they received as a participant or mentor.
            'announcements_posted' => MentorshipProgrammeAnnouncement::where('author_id', $user->id)->orderBy('posted_at')->get()
                ->map(fn (MentorshipProgrammeAnnouncement $a) => $this->announcement($a) + ['audience' => $a->audience])->all(),
            'announcements_received' => $this->announcementsReceived($user),
            // M7.9a (T16): reports the person made (never the outcome for anyone else), and moderation about them.
            'reports_made' => app(Reports::class)->madeBy($user),
            'moderation_about_me' => app(MentorshipModeration::class)->forPerson($user),
            // M7.9b (T16): the person's own feedback answers and check-ins; never what others said about them.
            'feedback_given' => app(Feedback::class)->givenBy($user),
            'check_ins' => app(CheckIns::class)->ownedBy($user),
            'blocks_made' => MentorshipBlock::where('blocker_id', $user->id)->orderBy('created_at')->get()
                ->map(fn (MentorshipBlock $b) => [
                    'blocked' => User::whereKey($b->blocked_id)->first(['id', 'first_name', 'last_name'])?->full_name,
                    'at' => $b->created_at->toIso8601ZuluString(),
                ])->all(),
        ];
    }

    /**
     * Announcements sent to the person while they were a participant or an active mentor of the programme.
     *
     * @return list<array<string, mixed>>
     */
    private function announcementsReceived(User $user): array
    {
        $windows = MentorshipProgrammeMember::where('mentee_id', $user->id)->get(['programme_id', 'joined_at', 'ended_at'])
            ->map(fn (MentorshipProgrammeMember $m) => [$m->programme_id, ['participants', 'both'], $m->joined_at, $m->ended_at])
            ->concat(MentorshipProgrammeMentor::where('user_id', $user->id)->whereNotNull('responded_at')->whereIn('status', [MentorshipProgrammeMentor::ACTIVE, MentorshipProgrammeMentor::LEFT])
                ->get(['programme_id', 'responded_at', 'ended_at'])
                ->map(fn (MentorshipProgrammeMentor $r) => [$r->programme_id, ['mentors', 'both'], $r->responded_at, $r->ended_at]));

        return $windows->flatMap(fn (array $w) => MentorshipProgrammeAnnouncement::where('programme_id', $w[0])->whereIn('audience', $w[1])
            ->where('posted_at', '>=', $w[2])->when($w[3] !== null, fn ($q) => $q->where('posted_at', '<=', $w[3]))->get())
            ->unique('id')->sortBy('posted_at')->map(fn (MentorshipProgrammeAnnouncement $a) => $this->announcement($a))->values()->all();
    }

    /** @return array<string, mixed> */
    private function announcement(MentorshipProgrammeAnnouncement $a): array
    {
        return ['programme' => MentorshipProgramme::whereKey($a->programme_id)->value('title'), 'body' => $a->body, 'posted_at' => $a->posted_at->toIso8601ZuluString()];
    }
}
