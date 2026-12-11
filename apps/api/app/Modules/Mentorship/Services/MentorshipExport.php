<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipBlock;
use App\Modules\Mentorship\Models\MentorshipProfileView;
use App\Modules\Mentorship\Models\MentorshipRequest;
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
                    'organisation' => $m->organisation?->name, 'status' => $m->status,
                    'started_at' => $m->started_at->toIso8601ZuluString(), 'ended_at' => $m->ended_at?->toIso8601ZuluString(),
                    'end_note' => $m->end_note,
                ])->all(),
            'shared_profile_views' => MentorshipProfileView::with(['viewer:id,first_name,last_name', 'organisation:id,name'])
                ->whereIn('mentorship_request_id', MentorshipRequest::where('mentee_id', $user->id)->select('id'))->orderBy('viewed_at')->get()
                ->map(fn (MentorshipProfileView $v) => app(RequestPresenter::class)->view($v))->all(),
            'blocks_made' => MentorshipBlock::where('blocker_id', $user->id)->orderBy('created_at')->get()
                ->map(fn (MentorshipBlock $b) => [
                    'blocked' => User::whereKey($b->blocked_id)->first(['id', 'first_name', 'last_name'])?->full_name,
                    'at' => $b->created_at->toIso8601ZuluString(),
                ])->all(),
        ];
    }
}
