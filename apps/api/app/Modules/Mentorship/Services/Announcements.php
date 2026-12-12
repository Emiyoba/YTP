<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorshipProgramme as Programme;
use App\Modules\Mentorship\Models\MentorshipProgrammeAnnouncement as Announcement;
use App\Modules\Mentorship\Models\MentorshipProgrammeMember as Member;
use App\Modules\Mentorship\Models\MentorshipProgrammeMentor as ProgrammeMentor;
use App\Modules\Mentorship\Notifications\MentorshipNotice;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Programme announcements (M7.8b, M7_8_PLAN §4.4, D-189, Q13). A programme's managers post one-way
 * announcements to its participants, its mentors or both. Nobody replies, so participants never see each other.
 * Each makes a list entry and an email (the "programmes" group) for every recipient, without the text.
 * Participants and mentors see the organisation as the sender, never the manager's name (as on the programme page).
 */
class Announcements
{
    /** Programmes that have people to tell: from publication until they end. */
    public const POSTABLE = [Programme::PUBLISHED, Programme::OPEN, Programme::CLOSED, Programme::ACTIVE];

    public function __construct(private readonly Programmes $programmes) {}

    /** @return Collection<int, Announcement> */
    public function forProgramme(Programme $programme): Collection
    {
        return Announcement::with('author:id,first_name,last_name')->where('programme_id', $programme->id)
            ->orderByDesc('posted_at')->orderByDesc('id')->limit(Announcement::SHOWN)->get();
    }

    public function post(OrganisationMember $actor, string $programmeId, string $audience, string $body): Announcement
    {
        return DB::transaction(function () use ($actor, $programmeId, $audience, $body) {
            $programme = $this->programmes->managed($actor, $programmeId);
            if (! in_array($programme->status, self::POSTABLE, true)) {
                throw ValidationException::withMessages(['body' => 'Announcements can be posted once the programme is published and until it ends.']);
            }
            if (Announcement::where('programme_id', $programme->id)->where('posted_at', '>', now()->subDay())->count() >= Announcement::PER_DAY) {
                throw ValidationException::withMessages(['body' => 'A programme can post at most '.Announcement::PER_DAY.' announcements a day.']);
            }
            $announcement = Announcement::create(['programme_id' => $programme->id, 'author_id' => $actor->user_id, 'audience' => $audience,
                'body' => $body, 'posted_at' => now()]);
            $this->programmes->event($programme, 'announcement', $announcement->id, null, $audience, 'announcement_posted', $actor->user);
            $this->tell($programme, $announcement);

            return $announcement;
        });
    }

    /** One list entry and email per recipient; a person who is both a participant and a mentor gets one. */
    private function tell(Programme $programme, Announcement $announcement): void
    {
        $organisation = $programme->organisation?->name ?? 'The organisation';
        $recipients = collect();
        if ($announcement->audience !== 'mentors') {
            Member::with('mentee')->where('programme_id', $programme->id)->whereIn('status', Member::OPEN)->get()
                ->each(fn (Member $m) => $m->mentee && $recipients->put($m->mentee->id, [$m->mentee, '/app/mentorship#my-programmes-heading']));
        }
        if ($announcement->audience !== 'participants') {
            ProgrammeMentor::with('user')->where('programme_id', $programme->id)->where('status', ProgrammeMentor::ACTIVE)->get()
                ->each(fn (ProgrammeMentor $r) => $r->user && ! $recipients->has($r->user->id) && $recipients->put($r->user->id, [$r->user, '/app/mentor#mentor-programmes-heading']));
        }
        $recipients->each(function (array $pair) use ($programme, $organisation) {
            /** @var User $user */
            [$user, $path] = $pair;
            $user->notify(MentorshipNotice::make('programme_announcement', "New announcement: {$programme->title}",
                ["{$organisation} posted an announcement in the programme \"{$programme->title}\". Open YTP to read it."], $path));
        });
    }
}
