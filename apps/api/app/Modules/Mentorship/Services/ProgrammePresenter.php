<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorshipProgramme as Programme;
use App\Modules\Mentorship\Models\MentorshipProgrammeAnnouncement as Announcement;
use App\Modules\Mentorship\Models\MentorshipProgrammeApplication as Application;
use App\Modules\Mentorship\Models\MentorshipProgrammeManager as Manager;
use App\Modules\Mentorship\Models\MentorshipProgrammeMember as Member;
use App\Modules\Mentorship\Models\MentorshipProgrammeMentor as ProgrammeMentor;
use App\Modules\Mentorship\Models\MentorshipProgrammeSupporter;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\OrganisationMember;

/**
 * What each side sees of a programme (M7.7a, M7_7_PLAN §4.2, D-179).
 *  - Mentees see the programme's public page: never managers' or mentors' names, and the places left only
 *    in "first come" mode.
 *  - Managers (and admins) see applications and participants; coordinators see participants, to match them.
 *  - An offered mentor sees the participant's name and what they wrote when applying, nothing more.
 */
class ProgrammePresenter
{
    /** Actions a manager may take in each status. */
    private const ACTIONS = [
        Programme::DRAFT => ['edit', 'publish', 'delete'],
        Programme::PUBLISHED => ['edit', 'open', 'start', 'suspend'],
        Programme::OPEN => ['edit', 'close', 'start', 'suspend'],
        Programme::CLOSED => ['edit', 'open', 'start', 'suspend'],
        Programme::ACTIVE => ['edit', 'complete', 'suspend'],
        Programme::SUSPENDED => ['resume'],
        Programme::COMPLETED => ['archive'],
        Programme::ARCHIVED => [],
    ];

    public function __construct(private readonly Programmes $programmes, private readonly OrganisationMentorship $organisations) {}

    /** @return array<string, mixed> */
    private function common(Programme $p): array
    {
        return [
            'id' => $p->id, 'title' => $p->title, 'summary' => $p->summary, 'description' => $p->description, 'objectives' => $p->objectives,
            'eligibility' => array_values($p->eligibility ?? []), 'admission' => $p->admission,
            'topics' => $p->topics->map(fn (MentorTopic $t) => ['id' => $t->id, 'name' => $t->name])->values(),
            'applications_open_on' => $p->applications_open_on->toDateString(), 'applications_close_on' => $p->applications_close_on->toDateString(),
            'starts_on' => $p->starts_on->toDateString(), 'ends_on' => $p->ends_on->toDateString(),
        ];
    }

    /** A row in the organisation's list. @return array<string, mixed> */
    public function row(Programme $p, OrganisationMember $viewer): array
    {
        return $this->common($p) + [
            'status' => $p->status, 'suspended_from' => $p->suspended_from, 'status_note' => $p->status_note,
            'places' => $p->places, 'per_mentor_limit' => $p->per_mentor_limit, 'places_taken' => $this->programmes->placesTaken($p),
            'applications_waiting' => Application::where('programme_id', $p->id)->where('status', Application::SUBMITTED)->count(),
            'waiting_for_mentor' => Member::where('programme_id', $p->id)->where('status', Member::WAITING)->count(),
            'matched' => Member::where('programme_id', $p->id)->where('status', Member::MATCHED)->count(),
            'you_manage' => $this->programmes->manages($viewer, $p),
            // §4.4: a manager's account went with no other manager left; an administrator adds one.
            'has_manager' => Manager::where('programme_id', $p->id)->exists(),
        ];
    }

    /** The programme page in the organisation's mentorship. @return array<string, mixed> */
    public function full(Programme $p, OrganisationMember $viewer): array
    {
        $manages = $this->programmes->manages($viewer, $p);
        $admin = $this->organisations->has($viewer, Key::ADMIN);
        $coordinator = $this->organisations->has($viewer, Key::COORDINATOR);
        $row = $this->row($p, $viewer) + [
            'can' => $manages ? self::ACTIONS[$p->status] : [],
            'you_coordinate' => $coordinator,
            'you_administer' => $admin,
            'managers' => Manager::with('member.user:id,first_name,last_name')->where('programme_id', $p->id)->orderBy('added_at')->get()
                ->map(fn (Manager $m) => ['id' => $m->id, 'member_id' => $m->organisation_member_id, 'name' => $m->member?->user?->full_name])->values(),
            'mentors' => ProgrammeMentor::with('user:id,first_name,last_name')->where('programme_id', $p->id)->whereIn('status', [ProgrammeMentor::INVITED, ProgrammeMentor::ACTIVE])
                ->orderBy('invited_at')->get()->map(fn (ProgrammeMentor $r) => ['id' => $r->id, 'user_id' => $r->user_id, 'name' => $r->user?->full_name, 'status' => $r->status])->values(),
            'members' => Member::with(['mentee:id,first_name,last_name', 'offeredMentor:id,first_name,last_name', 'mentorship.mentor:id,first_name,last_name'])
                ->where('programme_id', $p->id)->orderByRaw("CASE status WHEN 'waiting_for_mentor' THEN 0 WHEN 'offered' THEN 1 WHEN 'matched' THEN 2 ELSE 3 END")
                ->orderBy('joined_at')->limit(500)->get()->map(fn (Member $m) => $this->member($m))->values(),
        ];
        if ($manages || $admin) {
            $row['applications'] = Application::with('applicant:id,first_name,last_name')->where('programme_id', $p->id)
                ->orderByRaw("CASE status WHEN 'submitted' THEN 0 WHEN 'accepted' THEN 1 ELSE 2 END")->orderBy('created_at')->limit(500)->get()
                ->map(fn (Application $a) => $this->applicationForOrganisation($a))->values();
        }
        if ($manages) {
            $row['invitable_mentors'] = $this->programmes->invitableMentors($p)->map(fn (User $u) => ['user_id' => $u->id, 'name' => $u->full_name])->values();
        }

        return $row;
    }

    /** @return array<string, mixed> */
    public function applicationForOrganisation(Application $a): array
    {
        return [
            'id' => $a->id, 'applicant' => $a->applicant?->full_name, 'statement' => $a->statement, 'status' => $this->applicationStatus($a),
            'share_talent_profile' => $a->share_talent_profile, 'applied_at' => $a->created_at->toIso8601ZuluString(),
            'decided_at' => $a->decided_at?->toIso8601ZuluString(), 'decision_message' => $a->decision_message,
            'confirm_by' => $a->confirm_by?->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function member(Member $m): array
    {
        return [
            'id' => $m->id, 'mentee' => $m->mentee?->full_name, 'status' => $m->status,
            'offered_to' => $m->status === Member::OFFERED ? $m->offeredMentor?->full_name : null,
            'offer_expires_at' => $m->offer_expires_at?->toIso8601ZuluString(),
            'mentor' => $m->status === Member::MATCHED ? $m->mentorship?->mentor?->full_name : null,
            'joined_at' => $m->joined_at->toIso8601ZuluString(), 'ended_at' => $m->ended_at?->toIso8601ZuluString(), 'removal_reason' => $m->removal_reason,
        ];
    }

    /** A card in discovery. @return array<string, mixed> */
    public function card(Programme $p): array
    {
        return [
            'id' => $p->id, 'title' => $p->title, 'summary' => $p->summary, 'status' => $p->status, 'admission' => $p->admission,
            'organisation' => ['id' => $p->organisation_id, 'name' => $p->organisation?->name],
            'topics' => $p->topics->map(fn (MentorTopic $t) => $t->name)->values(),
            'applications_open_on' => $p->applications_open_on->toDateString(), 'applications_close_on' => $p->applications_close_on->toDateString(),
            'starts_on' => $p->starts_on->toDateString(), 'ends_on' => $p->ends_on->toDateString(),
            'places_left' => $p->admission === 'first_come' ? max(0, $p->places - $this->programmes->placesTaken($p)) : null,
        ];
    }

    /** The programme's public page for a mentee. @return array<string, mixed> */
    public function detail(Programme $p, User $viewer): array
    {
        $mine = Application::where('programme_id', $p->id)->where('applicant_id', $viewer->id)->orderByDesc('created_at')->first();

        return $this->card($p) + [
            'description' => $p->description, 'objectives' => $p->objectives, 'eligibility' => array_values($p->eligibility ?? []),
            'your_application' => $mine === null ? null : $this->forApplicant($mine),
            // M7.7b (P13): supporting organisations, with their statement and sponsored places.
            'supporters' => MentorshipProgrammeSupporter::with('organisation:id,name')->where('programme_id', $p->id)->where('status', MentorshipProgrammeSupporter::ACTIVE)
                ->orderBy('responded_at')->get()->map(fn (MentorshipProgrammeSupporter $s) => [
                    'name' => $s->organisation?->name, 'statement' => $s->statement, 'sponsored_places' => $s->sponsored_places,
                ])->values(),
            // M7.7b (§4.17): what the organisation sees of participants.
            'transparency' => WorkPresenter::PROGRAMME_TRANSPARENCY,
        ];
    }

    /** @return array<string, mixed> */
    public function forApplicant(Application $a): array
    {
        $member = Member::with('mentorship.mentor:id,first_name,last_name')->where('application_id', $a->id)->first();
        $programme = $a->programme;

        return [
            'id' => $a->id, 'status' => $this->applicationStatus($a), 'statement' => $a->statement, 'share_talent_profile' => $a->share_talent_profile,
            'programme' => $programme === null ? null : ['id' => $programme->id, 'title' => $programme->title, 'organisation' => $programme->organisation?->name,
                'status' => $programme->status, 'starts_on' => $programme->starts_on->toDateString(), 'ends_on' => $programme->ends_on->toDateString()],
            'applied_at' => $a->created_at->toIso8601ZuluString(), 'decision_message' => $a->decision_message,
            'confirm_by' => $a->status === Application::ACCEPTED ? $a->confirm_by?->toIso8601ZuluString() : null,
            // The participant sees "waiting for a mentor" while an offer is considered; never who it was offered to.
            'participation' => $member === null ? null : [
                'status' => $member->status === Member::OFFERED ? Member::WAITING : $member->status,
                'mentor' => $member->status === Member::MATCHED ? $member->mentorship?->mentor?->full_name : null,
                'mentorship_id' => $member->status === Member::MATCHED ? $member->mentorship_id : null,
                'removal_reason' => $member->removal_reason,
            ],
            // M7.8b (Q13): announcements to participants, while the person is or was a participant (not after leaving).
            'announcements' => $member !== null && in_array($member->status, [...Member::OPEN, Member::COMPLETED], true)
                ? $this->announcementsFor($a->programme_id, 'participants') : [],
        ];
    }

    /** @return array<string, mixed> */
    public function invitation(ProgrammeMentor $row): array
    {
        $p = $row->programme;

        return [
            'id' => $row->id, 'status' => $row->status, 'invited_at' => $row->invited_at->toIso8601ZuluString(),
            'programme' => ['id' => $p->id, 'title' => $p->title, 'summary' => $p->summary, 'organisation' => $p->organisation?->name, 'status' => $p->status,
                'starts_on' => $p->starts_on->toDateString(), 'ends_on' => $p->ends_on->toDateString(), 'per_mentor_limit' => $p->per_mentor_limit],
            // M7.8b (Q13): announcements to mentors, while the mentor holds an active place.
            'announcements' => $row->status === ProgrammeMentor::ACTIVE ? $this->announcementsFor($p->id, 'mentors') : [],
        ];
    }

    /** @return array<string, mixed> */
    public function offer(Member $m): array
    {
        return [
            'id' => $m->id, 'mentee' => $m->mentee?->full_name, 'statement' => $m->application?->statement,
            'programme' => ['id' => $m->programme_id, 'title' => $m->programme?->title, 'organisation' => $m->programme?->organisation?->name],
            'offer_expires_at' => $m->offer_expires_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * One announcement (M7.8b, Q13). Participants and mentors see the organisation as the sender; the programme's
     * own staff also see who posted it and to whom.
     *
     * @return array<string, mixed>
     */
    public function announcement(Announcement $a, bool $forStaff = false): array
    {
        return ['id' => $a->id, 'body' => $a->body, 'posted_at' => $a->posted_at->toIso8601ZuluString()]
            + ($forStaff ? ['audience' => $a->audience, 'author' => $a->author?->full_name ?? 'Deleted account'] : []);
    }

    /** @param  'participants'|'mentors'  $as  @return list<array<string, mixed>> */
    private function announcementsFor(string $programmeId, string $as): array
    {
        return Announcement::where('programme_id', $programmeId)->whereIn('audience', [$as, 'both'])->orderByDesc('posted_at')->orderByDesc('id')
            ->limit(Announcement::SHOWN)->get()->map(fn (Announcement $x) => $this->announcement($x))->values()->all();
    }

    /** An accepted place not confirmed in time shows as lapsed before the daily round marks it. */
    private function applicationStatus(Application $a): string
    {
        return $a->status === Application::ACCEPTED && ! $a->confirm_by?->isFuture() ? Application::LAPSED : $a->status;
    }
}
