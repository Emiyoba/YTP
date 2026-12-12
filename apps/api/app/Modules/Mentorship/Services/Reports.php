<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipMaterial;
use App\Modules\Mentorship\Models\MentorshipMaterialShare;
use App\Modules\Mentorship\Models\MentorshipMessage;
use App\Modules\Mentorship\Models\MentorshipModuleAssignment;
use App\Modules\Mentorship\Models\MentorshipModuleItem;
use App\Modules\Mentorship\Models\MentorshipProgramme;
use App\Modules\Mentorship\Models\MentorshipProgrammeAnnouncement;
use App\Modules\Mentorship\Models\MentorshipProgrammeMember;
use App\Modules\Mentorship\Models\MentorshipProgrammeMentor;
use App\Modules\Mentorship\Models\MentorshipReport as Report;
use App\Modules\Mentorship\Models\MentorshipSession;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reporting in mentorship (M7.9a, T2 to T4, D-199). A person reports only what they can already see; anything else
 * is a 404, so reports cannot be used to probe. Reports reach the restricted safeguarding queue; the reported side
 * never learns who reported. Optionally the reporter also blocks the person (T3, the existing block).
 */
class Reports
{
    private const DUPLICATE = 'You have already reported this. The YTP safeguarding team will look at it.';

    public function __construct(private readonly AuditLogger $audit, private readonly Blocks $blocks) {}

    /**
     * @param  array{target_type: string, target_id: string, reason: string, details?: ?string, also_block?: bool}  $data
     * @return array{report: Report, blocked: bool}
     */
    public function report(User $reporter, array $data): array
    {
        $context = $this->resolve($reporter, $data['target_type'], $data['target_id']);
        abort_if($context === null, 404);
        if (Report::where('reporter_id', $reporter->id)->where('created_at', '>=', now()->subDay())->count() >= Report::PER_DAY) {
            throw ValidationException::withMessages(['report' => 'You have sent '.Report::PER_DAY.' reports in the last day. Try again tomorrow, or contact YTP if someone is in danger.']);
        }
        if (Report::where('reporter_id', $reporter->id)->where('target_type', $data['target_type'])->where('target_id', $data['target_id'])->where('status', Report::OPEN)->exists()) {
            throw ValidationException::withMessages(['report' => self::DUPLICATE]);
        }
        try {
            // Its own savepoint, so a simultaneous duplicate fails here without breaking an outer transaction.
            $report = DB::transaction(fn () => Report::create([
                'reporter_id' => $reporter->id, 'automatic' => false, 'target_type' => $data['target_type'], 'target_id' => $data['target_id'],
                'subject_id' => $context['subject_id'], 'mentorship_id' => $context['mentorship_id'], 'programme_id' => $context['programme_id'],
                'organisation_id' => $context['organisation_id'], 'reason' => $data['reason'], 'details' => ($data['details'] ?? null) ?: null, 'status' => Report::OPEN,
            ]));
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'mentorship_reports_open_person_unique')) {
                throw ValidationException::withMessages(['report' => self::DUPLICATE]);
            }
            throw $e;
        }
        // The reporter is recorded for misuse checks (T4); the audit entry never carries the details.
        $this->audit->record('mentorship.report.created', $reporter, $report, metadata: [
            'report_id' => $report->id, 'target_type' => $report->target_type, 'reason' => $report->reason,
        ]);

        $blocked = false;
        if (($data['also_block'] ?? false) && $context['subject_id'] !== null && $context['subject_id'] !== $reporter->id && $context['block_from'] !== null) {
            $this->blocks->block($reporter, $context['block_from'][0], $context['block_from'][1]);
            $blocked = true;
        }

        return ['report' => $report, 'blocked' => $blocked];
    }

    /**
     * T11 (M7.9b): an automatic report about a person, from repeated feedback concerns. One open at a time.
     */
    public function automatic(string $subjectId, ?string $mentorshipId): ?Report
    {
        if (Report::where('subject_id', $subjectId)->where('automatic', true)->where('status', Report::OPEN)->exists()) {
            return null;
        }
        $profileId = MentorProfile::where('user_id', $subjectId)->value('id');
        try {
            $report = DB::transaction(fn () => Report::create([
                'reporter_id' => null, 'automatic' => true, 'target_type' => $profileId ? 'mentor_profile' : 'mentorship',
                'target_id' => $profileId ?? $mentorshipId, 'subject_id' => $subjectId, 'mentorship_id' => $mentorshipId,
                'reason' => 'repeated_concerns', 'details' => 'Opened automatically: low "respectful" feedback from at least two different people within 90 days.',
                'status' => Report::OPEN,
            ]));
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'mentorship_reports_open_automatic_unique')) {
                return null;
            }
            throw $e;
        }
        $this->audit->record('mentorship.report.flagged', null, $report, metadata: ['report_id' => $report->id, 'reason' => 'repeated_concerns']);

        return $report;
    }

    /** The reports a person made, for their data download (T16): never the outcome for anyone else. @return list<array<string, mixed>> */
    public function madeBy(User $user): array
    {
        return Report::where('reporter_id', $user->id)->orderByDesc('created_at')->limit(500)->get()
            ->map(fn (Report $r) => [
                'target_type' => $r->target_type, 'reason' => $r->reason, 'details' => $r->details,
                'status' => $r->isOpen() ? 'open' : 'closed', 'created_at' => $r->created_at->toIso8601ZuluString(),
            ])->all();
    }

    /**
     * What the reporter can see behind a target, or null (a 404). `block_from` is what the existing block takes.
     *
     * @return ?array{subject_id: ?string, mentorship_id: ?string, programme_id: ?string, organisation_id: ?string, block_from: ?array{0: string, 1: string}}
     */
    private function resolve(User $user, string $type, string $id): ?array
    {
        return match ($type) {
            'mentor_profile' => $this->profile($user, $id),
            'mentorship' => $this->mentorship($user, $id),
            'message' => $this->message($user, $id),
            'material' => $this->material($user, $id),
            'session' => $this->session($user, $id),
            'programme' => $this->programme($id),
            'announcement' => $this->announcement($user, $id),
            default => null,
        };
    }

    private function profile(User $user, string $id): ?array
    {
        $profile = MentorProfile::find($id);
        // A profile anyone signed in may see in discovery, or one the person already mentors or is mentored by.
        if ($profile === null || $profile->user_id === $user->id) {
            return null;
        }
        $seen = $profile->status === MentorProfile::PUBLISHED
            || Mentorship::where('mentor_id', $profile->user_id)->where('mentee_id', $user->id)->exists();

        return $seen ? $this->context($profile->user_id, null, null, null, ['mentor_profile', $profile->id]) : null;
    }

    private function mentorship(User $user, string $id): ?array
    {
        $m = Mentorship::whereKey($id)->where(fn ($q) => $q->where('mentor_id', $user->id)->orWhere('mentee_id', $user->id))->first();
        if ($m === null) {
            return null;
        }

        return $this->context($m->otherId($user->id), $m->id, $m->programme_id, $m->organisation_id, ['mentorship', $m->id]);
    }

    private function message(User $user, string $id): ?array
    {
        $message = MentorshipMessage::find($id);
        if ($message === null || $message->sender_id === $user->id) {
            return null;
        }
        $m = Mentorship::whereKey($message->mentorship_id)->where(fn ($q) => $q->where('mentor_id', $user->id)->orWhere('mentee_id', $user->id))->first();
        if ($m === null) {
            return null;
        }

        return $this->context($message->sender_id, $m->id, $m->programme_id, $m->organisation_id, ['mentorship', $m->id]);
    }

    private function material(User $user, string $id): ?array
    {
        $material = MentorshipMaterial::find($id);
        if ($material === null || $material->owner_user_id === $user->id) {
            return null;
        }
        $mine = Mentorship::where(fn ($q) => $q->where('mentor_id', $user->id)->orWhere('mentee_id', $user->id))->select('id');
        $share = MentorshipMaterialShare::where('material_id', $material->id)->whereIn('mentorship_id', $mine)->orderByDesc('shared_at')->first();
        $mentorshipId = $share?->mentorship_id;
        if ($mentorshipId === null) {
            $modules = MentorshipModuleItem::where('material_id', $material->id)->select('module_id');
            $mentorshipId = MentorshipModuleAssignment::whereIn('module_id', $modules)->whereIn('mentorship_id', $mine)->value('mentorship_id');
        }
        if ($mentorshipId === null) {
            return null;
        }
        $m = Mentorship::find($mentorshipId);

        return $this->context($material->owner_user_id, $m?->id, $m?->programme_id, $material->owner_organisation_id, null);
    }

    private function session(User $user, string $id): ?array
    {
        $session = MentorshipSession::find($id);
        if ($session === null) {
            return null;
        }
        $m = $session->mentorship_id ? Mentorship::find($session->mentorship_id) : null;
        $takesPart = ($m !== null && in_array($user->id, [$m->mentor_id, $m->mentee_id], true))
            || MentorshipSessionParticipant::where('session_id', $session->id)->where('user_id', $user->id)->exists();
        if (! $takesPart) {
            return null;
        }
        $subject = $m !== null ? $m->otherId($user->id) : ($session->organiser_id !== $user->id ? $session->organiser_id : null);

        return $this->context($subject, $m?->id, $m?->programme_id ?? $session->programme_id ?? null, $m?->organisation_id, $m ? ['mentorship', $m->id] : null);
    }

    private function programme(string $id): ?array
    {
        $programme = MentorshipProgramme::find($id);
        // Any signed-in account may report a programme it could find; drafts and archived ones cannot be seen.
        if ($programme === null || ! in_array($programme->status, MentorshipProgramme::LISTED, true)) {
            return null;
        }

        return $this->context(null, null, $programme->id, $programme->organisation_id, null);
    }

    private function announcement(User $user, string $id): ?array
    {
        $announcement = MentorshipProgrammeAnnouncement::find($id);
        if ($announcement === null) {
            return null;
        }
        $pid = $announcement->programme_id;
        $participant = $announcement->audience !== 'mentors' && MentorshipProgrammeMember::where('programme_id', $pid)->where('mentee_id', $user->id)
            ->whereIn('status', [...MentorshipProgrammeMember::OPEN, MentorshipProgrammeMember::COMPLETED])->exists();
        $mentor = $announcement->audience !== 'participants' && MentorshipProgrammeMentor::where('programme_id', $pid)->where('user_id', $user->id)
            ->where('status', MentorshipProgrammeMentor::ACTIVE)->exists();
        if (! $participant && ! $mentor) {
            return null;
        }

        return $this->context(null, null, $pid, MentorshipProgramme::whereKey($pid)->value('organisation_id'), null);
    }

    /** @param ?array{0: string, 1: string} $blockFrom */
    private function context(?string $subject, ?string $mentorship, ?string $programme, ?string $organisation, ?array $blockFrom): array
    {
        return ['subject_id' => $subject, 'mentorship_id' => $mentorship, 'programme_id' => $programme, 'organisation_id' => $organisation, 'block_from' => $blockFrom];
    }
}
