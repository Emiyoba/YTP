<?php

namespace App\Modules\Opportunities\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Opportunities\Models\Application;
use App\Modules\Opportunities\Models\Interview;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Interview scheduling (M3.9.3, M3_9_PLAN §2C, D-128 J6, J7).
 *  - members who may handle a posting's applications propose an interview for a shortlisted
 *    application; proposing again replaces the open one;
 *  - the applicant accepts or asks for another time with a message;
 *  - the organisation cancels with a reason; deciding or withdrawing the application cancels an open
 *    interview automatically.
 * The place, link and notes are seen only by the applicant and the members who may see the
 * application. Audit entries carry ids only.
 */
class Interviews
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly OpportunityNotifier $notifier,
    ) {}

    /** @return Collection<int, Interview> newest first */
    public function forApplication(Application $application): Collection
    {
        return Interview::where('application_id', $application->id)->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    /** @param array{starts_at: Carbon, duration_minutes: int, mode: string, location?: ?string, video_link?: ?string, note?: ?string} $data */
    public function propose(User $actor, Application $application, array $data): Interview
    {
        $startsAt = $data['starts_at'];
        if ($startsAt->lessThanOrEqualTo(now()) || $startsAt->greaterThan(now()->addDays(Interview::MAX_DAYS_AHEAD))) {
            throw ValidationException::withMessages(['starts_at' => 'Choose a time in the future, at most '.Interview::MAX_DAYS_AHEAD.' days ahead.']);
        }

        return DB::transaction(function () use ($actor, $application, $data, $startsAt) {
            $locked = Application::whereKey($application->id)->lockForUpdate()->firstOrFail();
            if ($locked->anonymised_at !== null || $locked->status !== Application::SHORTLISTED) {
                abort(409, 'Interviews can be arranged only for shortlisted applications.');
            }
            $open = Interview::where('application_id', $locked->id)->whereIn('status', Interview::OPEN)->lockForUpdate()->first();
            if ($open !== null) {
                $open->forceFill(['status' => Interview::REPLACED, 'closed_at' => now()])->save();
            }
            $interview = Interview::create([
                'application_id' => $locked->id, 'proposed_by' => $actor->id, 'starts_at' => $startsAt, 'status' => Interview::PROPOSED,
                'duration_minutes' => $data['duration_minutes'], 'mode' => $data['mode'],
                'location' => $data['mode'] === 'in_person' ? trim((string) $data['location']) : null,
                'video_link' => $data['mode'] === 'video' ? trim((string) $data['video_link']) : null,
                'note' => isset($data['note']) && trim($data['note']) !== '' ? trim($data['note']) : null,
            ]);
            $this->audit->record($open ? 'interview.rescheduled' : 'interview.proposed', $actor, $interview,
                metadata: ['application_id' => $locked->id, 'interview_id' => $interview->id, 'replaced_id' => $open?->id]);
            $this->notifier->interviewProposed($locked, $interview, $open !== null);

            return $interview;
        });
    }

    /** The applicant's answer: accept, or ask for another time with a message. */
    public function respond(User $applicant, Application $application, Interview $interview, bool $accept, ?string $message): Interview
    {
        return DB::transaction(function () use ($applicant, $application, $interview, $accept, $message) {
            $locked = Interview::whereKey($interview->id)->where('application_id', $application->id)->lockForUpdate()->firstOrFail();
            $allowed = $accept ? [Interview::PROPOSED] : [Interview::PROPOSED, Interview::ACCEPTED];
            if (! in_array($locked->status, $allowed, true) || $locked->starts_at->isPast()) {
                abort(409, $accept ? 'This interview can no longer be accepted.' : 'You can no longer ask for another time for this interview.');
            }
            $message = $message === null ? null : trim($message);
            if (! $accept && ($message === null || mb_strlen($message) < 2)) {
                throw ValidationException::withMessages(['message' => 'Say which days or times suit you better.']);
            }
            $locked->forceFill([
                'status' => $accept ? Interview::ACCEPTED : Interview::CHANGE_REQUESTED,
                'applicant_message' => $accept ? $locked->applicant_message : $message, 'responded_at' => now(),
            ])->save();
            $this->audit->record($accept ? 'interview.accepted' : 'interview.change_requested', $applicant, $locked,
                metadata: ['application_id' => $application->id, 'interview_id' => $locked->id]);
            $this->notifier->interviewAnswered($application, $locked);

            return $locked;
        });
    }

    public function cancel(User $actor, Application $application, Interview $interview, string $reason): Interview
    {
        return DB::transaction(function () use ($actor, $application, $interview, $reason) {
            $locked = Interview::whereKey($interview->id)->where('application_id', $application->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, Interview::OPEN, true)) {
                abort(409, 'This interview is no longer open.');
            }
            $locked->forceFill(['status' => Interview::CANCELLED, 'cancelled_by' => 'organisation', 'cancel_reason' => trim($reason), 'closed_at' => now()])->save();
            $this->audit->record('interview.cancelled', $actor, $locked, metadata: ['application_id' => $application->id, 'interview_id' => $locked->id]);
            $this->notifier->interviewCancelled($application, $locked, toApplicant: true);

            return $locked;
        });
    }

    /**
     * Cancels the open interview when the application is decided or withdrawn (inside the caller's
     * transaction). The organisation is told when the applicant withdrew; the applicant already
     * receives the decision.
     */
    public function cancelForApplication(Application $application, string $why): void
    {
        $open = Interview::where('application_id', $application->id)->whereIn('status', Interview::OPEN)->lockForUpdate()->first();
        if ($open === null) {
            return;
        }
        $reason = $why === Application::WITHDRAWN ? 'The applicant withdrew the application.' : 'The application was decided.';
        $open->forceFill(['status' => Interview::CANCELLED, 'cancelled_by' => 'automatic', 'cancel_reason' => $reason, 'closed_at' => now()])->save();
        $this->audit->record('interview.cancelled', null, $open, metadata: ['application_id' => $application->id, 'interview_id' => $open->id, 'automatic' => $why]);
        if ($why === Application::WITHDRAWN) {
            $this->notifier->interviewCancelled($application, $open, toApplicant: false);
        }
    }

    /** @return array<string, mixed> */
    public static function present(Interview $i): array
    {
        return [
            'id' => $i->id, 'starts_at' => $i->starts_at->toIso8601ZuluString(), 'duration_minutes' => $i->duration_minutes,
            'mode' => $i->mode, 'location' => $i->location, 'video_link' => $i->video_link, 'note' => $i->note,
            'status' => $i->status, 'applicant_message' => $i->applicant_message,
            'responded_at' => $i->responded_at?->toIso8601ZuluString(), 'cancel_reason' => $i->cancel_reason,
            'cancelled_by' => $i->cancelled_by, 'created_at' => $i->created_at->toIso8601ZuluString(),
        ];
    }
}
