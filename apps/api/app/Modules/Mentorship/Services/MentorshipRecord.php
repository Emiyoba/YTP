<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Cvs\Services\CvPdfRenderer;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipActionItem as Action;
use App\Modules\Mentorship\Models\MentorshipAgreement as Agreement;
use App\Modules\Mentorship\Models\MentorshipEvent;
use App\Modules\Mentorship\Models\MentorshipGoal;
use App\Modules\Mentorship\Models\MentorshipMilestone as Milestone;
use App\Modules\Mentorship\Models\MentorshipReflection as Reflection;
use App\Modules\Mentorship\Models\MentorshipSession as Session;
use Carbon\CarbonInterface;
use Dompdf\Dompdf;
use Illuminate\Validation\ValidationException;

/**
 * The progress timeline and the end-of-mentorship summary (M7.5b §4.5, H28, D-161). Both are built only from
 * records both people already see: never private notes, unshared reflections or meeting links. The summary
 * records participation, not certification or competence.
 */
class MentorshipRecord
{
    public const DISCLAIMER = 'This summary records taking part in a mentorship on the Youth Talent Portal. It is not a certificate '
        .'and does not assess or certify skills or competence.';

    public function __construct(private readonly MentorshipWork $work, private readonly CvPdfRenderer $renderer) {}

    /** @return list<array{at: string, kind: string, text: string}> */
    public function timeline(User $viewer, string $mentorshipId): array
    {
        $m = $this->work->mentorship($viewer, $mentorshipId);
        $items = [];
        $add = function (?CarbonInterface $at, string $kind, string $text) use (&$items): void {
            if ($at !== null) {
                $items[] = ['at' => $at->copy()->utc()->toIso8601ZuluString(), 'kind' => $kind, 'text' => $text];
            }
        };

        $add($m->started_at, 'started', 'The mentorship started.');
        foreach (MentorshipEvent::where('mentorship_id', $m->id)->whereIn('event', ['paused', 'resumed', 'agreement_accepted', 'action_done', 'material_shared', 'module_assigned'])->orderBy('id')->get() as $e) {
            $add($e->created_at, $e->event, match ($e->event) {
                'paused' => 'The mentorship was paused.',
                'resumed' => 'The mentorship resumed.',
                'agreement_accepted' => 'Agreement '.mb_strtolower((string) $e->note).' was accepted.',
                'material_shared' => 'Material shared: '.$e->note,
                'module_assigned' => 'Module assigned: '.$e->note,
                default => 'Action done: '.$e->note,
            });
        }
        foreach (Session::where('mentorship_id', $m->id)->whereIn('status', [Session::SCHEDULED, Session::COMPLETED, Session::MISSED, Session::DISPUTED])->orderBy('starts_at')->get() as $s) {
            if ($s->status === Session::SCHEDULED && $s->starts_at->isFuture()) {
                continue;
            }
            $add($s->starts_at, 'session', "Session \"{$s->title}\": ".match ($s->status) {
                Session::COMPLETED => 'took place',
                Session::MISSED => 'missed',
                Session::DISPUTED => 'outcome disputed',
                default => 'outcome not recorded',
            }.'.');
        }
        foreach (Milestone::where('mentorship_id', $m->id)->where('status', Milestone::ACHIEVED)->get() as $ms) {
            $add($ms->confirmed_at, 'milestone', "Milestone achieved: {$ms->title}");
        }
        foreach (Reflection::where('mentorship_id', $m->id)->where('shared', true)->get() as $r) {
            $add($r->shared_at, 'reflection', 'The mentee shared a reflection.');
        }
        if ($m->ended_at !== null) {
            $add($m->ended_at, 'ended', 'The mentorship ended.');
        }
        usort($items, fn ($a, $b) => strcmp($a['at'], $b['at']));

        return $items;
    }

    /** The summary, once the mentorship has ended (completed or cancelled). @return array<string, mixed> */
    public function summary(User $viewer, string $mentorshipId): array
    {
        $m = $this->work->mentorship($viewer, $mentorshipId);
        if ($m->isOpen()) {
            throw ValidationException::withMessages(['mentorship' => 'The summary is available once the mentorship has ended.']);
        }
        $m->loadMissing(['mentor', 'mentee', 'organisation']);
        $agreement = Agreement::where('mentorship_id', $m->id)->where('status', Agreement::ACCEPTED)->first();
        $held = Session::where('mentorship_id', $m->id)->where('status', Session::COMPLETED)->orderBy('starts_at')->get();

        return [
            'mentee' => $m->mentee?->full_name ?? 'Deleted account',
            'mentor' => $m->mentor?->full_name ?? 'Deleted account',
            'organisation' => $m->organisation?->name,
            'started_at' => $m->started_at->toDateString(),
            'ended_at' => $m->ended_at?->toDateString(),
            'status' => $m->status === Mentorship::COMPLETED ? 'completed' : 'ended early',
            'agreement' => $agreement ? ['frequency' => $agreement->frequency, 'expected_months' => $agreement->expected_months] : null,
            'goals' => MentorshipGoal::with('milestones')->where('mentorship_id', $m->id)->where('status', MentorshipGoal::ACTIVE)->orderBy('position')->get()
                ->map(fn (MentorshipGoal $g) => [
                    'title' => $g->title,
                    'achieved' => $g->milestones->where('status', Milestone::ACHIEVED)->map(fn (Milestone $ms) => [
                        'title' => $ms->title, 'on' => $ms->confirmed_at?->toDateString(),
                    ])->values()->all(),
                ])->all(),
            'sessions_held' => $held->count(),
            'session_dates' => $held->map(fn (Session $s) => $s->starts_at->toDateString())->all(),
            'actions_done' => Action::where('mentorship_id', $m->id)->whereNotNull('done_at')->count(),
            'disclaimer' => self::DISCLAIMER,
            'can_download' => $m->mentee_id === $viewer->id,
        ];
    }

    /** The mentee's PDF of the summary, rendered on demand and never stored. */
    public function summaryPdf(User $viewer, string $mentorshipId): string
    {
        $summary = $this->summary($viewer, $mentorshipId);
        abort_unless($summary['can_download'], 403);
        $dompdf = new Dompdf($this->renderer->options());
        $dompdf->loadHtml(view('mentorship.summary', ['s' => $summary])->render(), 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
