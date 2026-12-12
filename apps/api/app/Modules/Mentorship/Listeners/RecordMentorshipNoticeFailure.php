<?php

namespace App\Modules\Mentorship\Listeners;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorshipNoticeFailure;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobFailed;
use Throwable;

/**
 * M7.8a (M7_8_PLAN Q6, D-189): when a mentorship email has still failed after the queue's retries, record
 * who missed which notice (never the content or the address). The notice is already in their list in YTP.
 */
class RecordMentorshipNoticeFailure
{
    public function handle(JobFailed $event): void
    {
        $command = $event->job->payload()['data']['command'] ?? null;
        if (! is_string($command) || ! str_contains($command, 'SendQueuedNotifications')) {
            return;
        }
        try {
            $job = unserialize($command);
        } catch (Throwable) {
            return;
        }
        if (! $job instanceof SendQueuedNotifications || ! $job->notification instanceof OpportunityNotice) {
            return;
        }
        $notice = $job->notification;
        if ($notice->workspace !== 'mentorship' || ! in_array('mail', (array) $job->channels, true)) {
            return;
        }
        foreach ($job->notifiables as $user) {
            if ($user instanceof User) {
                MentorshipNoticeFailure::create([
                    'user_id' => $user->id, 'kind' => mb_substr($notice->kind, 0, 60), 'subject_id' => $notice->extra['session_id'] ?? null,
                    'error' => mb_substr(class_basename($event->exception), 0, 120), 'failed_at' => now(),
                ]);
            }
        }
    }
}
