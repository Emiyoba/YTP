<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipCheckin as Checkin;
use App\Modules\Mentorship\Models\MentorshipSetting as Setting;
use App\Modules\Mentorship\Notifications\MentorshipNotice;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * Check-ins (M7.9b, T12, D-202): every 28 days (a setting) of an active mentorship, the mentee is asked "How is your
 * mentorship going?" (going well, okay, not going well; an optional comment). It can be skipped and closes unanswered
 * after 14 days. Only YTP staff with `mentorship.monitor` read answers; the mentor never does. "Not going well" is a
 * check-in alert; staff record a follow-up, which sends the mentee a gentle message on how to report a concern.
 */
class CheckIns
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** The daily round: new check-ins that are due, and lapses. @return array{created: int, closed: int} */
    public function run(): array
    {
        $closed = Checkin::whereNull('answered_at')->whereNull('closed_at')->where('due_at', '<', now()->subDays(Checkin::OPEN_DAYS))->update(['closed_at' => now()]);
        // Check-ins of mentorships no longer active close too.
        $closed += Checkin::whereNull('answered_at')->whereNull('closed_at')
            ->whereHas('mentorship', fn ($q) => $q->where('status', '<>', Mentorship::ACTIVE))->update(['closed_at' => now()]);

        $every = Setting::get('checkin_days');
        $created = 0;
        $due = Mentorship::with('mentee')->where('status', Mentorship::ACTIVE)->where('started_at', '<=', now()->subDays($every))
            ->whereDoesntHave('checkins', fn ($q) => $q->where('due_at', '>', now()->subDays($every)))->limit(2000)->get();
        foreach ($due as $m) {
            if ($m->mentee === null) {
                continue;
            }
            try {
                $checkin = Checkin::create(['mentorship_id' => $m->id, 'mentee_id' => $m->mentee_id, 'due_at' => now()]);
            } catch (QueryException $e) {
                if (str_contains($e->getMessage(), 'mentorship_checkins_open_unique')) {
                    continue;
                }
                throw $e;
            }
            $m->mentee->notify(MentorshipNotice::make('mentorship_checkin', 'How is your mentorship going?', [
                'YTP asks every few weeks how your mentorship is going. Only the YTP team reads your answer, never your mentor. You can skip it.',
            ], '/app/mentorship', 'checkin:'.$checkin->id));
            $created++;
        }

        return ['created' => $created, 'closed' => $closed];
    }

    /** The mentee's open check-ins. @return list<array<string, mixed>> */
    public function openFor(User $user): array
    {
        return Checkin::with('mentorship.mentor:id,first_name,last_name')->where('mentee_id', $user->id)->whereNull('answered_at')->whereNull('closed_at')
            ->orderBy('due_at')->limit(10)->get()
            ->map(fn (Checkin $c) => ['id' => $c->id, 'mentorship_id' => $c->mentorship_id, 'mentor' => $c->mentorship?->mentor?->full_name ?? 'Deleted account',
                'due_at' => $c->due_at->toIso8601ZuluString()])->values()->all();
    }

    public function answer(User $user, string $id, ?string $answer, ?string $comment): Checkin
    {
        $checkin = Checkin::whereKey($id)->where('mentee_id', $user->id)->first();
        abort_if($checkin === null, 404);
        if (! $checkin->isOpen()) {
            abort(409, 'This check-in is closed.');
        }
        if ($answer === null) {
            // Skipping is never shown to anyone (T12).
            $checkin->forceFill(['closed_at' => now()])->save();

            return $checkin;
        }
        $comment = $comment !== null ? trim($comment) : '';
        $checkin->forceFill(['answer' => $answer, 'comment' => $comment === '' ? null : $comment, 'answered_at' => now()])->save();
        $this->audit->record('mentorship.checkin.answered', $user, $checkin, metadata: ['mentorship_id' => $checkin->mentorship_id]);

        return $checkin;
    }

    /** Staff: "not going well" answers waiting for a follow-up. @return list<array<string, mixed>> */
    public function alerts(): array
    {
        return Checkin::with('mentorship.mentor:id,first_name,last_name', 'mentee:id,first_name,last_name')->where('answer', 'not_well')->whereNull('followed_up_at')
            ->orderBy('answered_at')->limit(200)->get()
            ->map(fn (Checkin $c) => ['id' => $c->id, 'mentorship_id' => $c->mentorship_id, 'mentee' => $c->mentee?->full_name ?? 'Deleted account',
                'mentor' => $c->mentorship?->mentor?->full_name ?? 'Deleted account', 'comment' => $c->comment,
                'answered_at' => $c->answered_at?->toIso8601ZuluString()])->values()->all();
    }

    public function followUp(User $staff, string $id, string $note): Checkin
    {
        $checkin = Checkin::with('mentee')->whereKey($id)->first();
        abort_if($checkin === null, 404);
        if ($checkin->answer !== 'not_well' || $checkin->followed_up_at !== null) {
            throw ValidationException::withMessages(['checkin' => 'Only an unanswered "not going well" check-in can be followed up.']);
        }
        $checkin->forceFill(['followed_up_by' => $staff->id, 'follow_up_note' => trim($note), 'followed_up_at' => now()])->save();
        $this->audit->record('mentorship.checkin.followed_up', $staff, $checkin, metadata: ['mentorship_id' => $checkin->mentorship_id]);
        $checkin->mentee?->notify(MentorshipNotice::make('mentorship_checkin_follow_up', 'Thank you for telling us how your mentorship is going', [
            'You told YTP your mentorship is not going well. If you feel unsafe or something is wrong, use "Report" on the mentorship page: the YTP safeguarding team reads every report, and your mentor is not told who reported.',
            'You can also pause or end the mentorship at any time.',
        ], "/app/mentorship/m/{$checkin->mentorship_id}", 'checkin_follow_up:'.$checkin->id));

        return $checkin;
    }

    /** The person's own check-ins, for their data download (T16). @return list<array<string, mixed>> */
    public function ownedBy(User $user): array
    {
        return Checkin::where('mentee_id', $user->id)->orderByDesc('due_at')->limit(500)->get()
            ->map(fn (Checkin $c) => ['mentorship_id' => $c->mentorship_id, 'due_at' => $c->due_at->toIso8601ZuluString(), 'answer' => $c->answer,
                'comment' => $c->comment, 'answered_at' => $c->answered_at?->toIso8601ZuluString()])->values()->all();
    }
}
