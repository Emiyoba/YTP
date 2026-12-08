<?php

namespace App\Modules\Opportunities\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Opportunities\Models\Application;
use App\Modules\Opportunities\Models\ApplicationEmailBatch;
use App\Modules\Opportunities\Models\EmployerNoticePreference;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Organisations hear about each application straight away (M3.10.1, M3_10_PLAN §1, D-134 T1, T2).
 * Recipients are the owners and the posting's creator, as before (recruiters hear only about their own
 * postings), unless they chose "one summary a day".
 *  - In YTP: while the person has an unread "new applications" notice for the posting, the next
 *    application updates it ("3 new applications …") and moves it to the top; once read, the next
 *    application starts a new notice. The list entry is written in the same transaction, under a lock
 *    per person and posting, so two applications at once never make two entries.
 *  - By email: the application that opens an hour is emailed at once; later ones in that hour are
 *    counted and emailed together when the hour ends (the five-minute sweep, `ytp:application-emails`).
 * Notices never name the applicant: the organisation opens YTP to see who applied.
 */
class ApplicationNotices
{
    public const GROUP = 'instant';

    public function __construct(
        private readonly OpportunityNotifier $notifier,
        private readonly AuditLogger $audit,
    ) {}

    public function received(Application $application): void
    {
        $application->loadMissing('posting.organisation');
        $posting = $application->posting;
        if ($posting === null || $application->status === Application::WITHDRAWN) {
            return;
        }
        foreach ($this->notifier->organisationRecipients($posting->organisation, $posting) as $user) {
            if (EmployerNoticePreference::modeFor($user->id, $posting->organisation_id) === EmployerNoticePreference::DAILY) {
                continue;
            }
            DB::transaction(function () use ($user, $posting) {
                DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["application-notice:{$user->id}:{$posting->id}"]);
                $this->updateList($user, $posting);
                $this->email($user, $posting);
            });
        }
    }

    private function updateList(User $user, Posting $posting): void
    {
        $existing = DatabaseNotification::query()->where('notifiable_type', User::class)->where('notifiable_id', $user->id)
            ->whereNull('read_at')->where('data->kind', 'new_applications')->where('data->group', self::GROUP)
            ->where('data->posting_id', $posting->id)->lockForUpdate()->first();
        $count = $existing === null ? 1 : ((int) ($existing->data['count'] ?? 1)) + 1;
        $data = [
            'kind' => 'new_applications',
            'workspace' => 'employer',
            'title' => $count === 1 ? "New application for {$posting->title}" : "{$count} new applications for {$posting->title}",
            'body' => $count === 1 ? "{$posting->title} received a new application." : "{$posting->title} received {$count} new applications since you last looked.",
            'link' => self::applicationsPath($posting),
            'posting_id' => $posting->id,
            'count' => $count,
            'group' => self::GROUP,
        ];
        if ($existing !== null) {
            // Newest first: an updated notice moves to the top of the list.
            $existing->forceFill(['data' => $data, 'created_at' => now(), 'updated_at' => now()])->save();

            return;
        }
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => OpportunityNotice::class, 'notifiable_type' => User::class, 'notifiable_id' => $user->id,
            'data' => json_encode($data), 'read_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function email(User $user, Posting $posting): void
    {
        $open = ApplicationEmailBatch::where('user_id', $user->id)->where('posting_id', $posting->id)
            ->whereNull('sent_at')->where('window_ends_at', '>', now())->lockForUpdate()->first();
        if ($open !== null) {
            $open->increment('applications');

            return;
        }
        ApplicationEmailBatch::create([
            'user_id' => $user->id, 'posting_id' => $posting->id, 'window_starts_at' => now(),
            'window_ends_at' => now()->addMinutes(ApplicationEmailBatch::WINDOW_MINUTES), 'applications' => 0,
        ]);
        Notification::send($user, new OpportunityNotice('new_applications', 'employer', "New application for {$posting->title}",
            [
                "{$posting->title} received a new application.",
                'Open the applications on YTP to review it. If more people apply in the next hour, they are sent together in one email.',
            ],
            self::applicationsPath($posting), channels: ['mail']));
    }

    /**
     * The five-minute sweep: emails the applications gathered in each hour that has ended (one email per
     * person and posting), and closes empty hours.
     */
    public function sweep(): int
    {
        $sent = 0;
        foreach (ApplicationEmailBatch::whereNull('sent_at')->where('window_ends_at', '<=', now())->orderBy('window_ends_at')->limit(500)->pluck('id') as $id) {
            $sent += DB::transaction(function () use ($id) {
                $batch = ApplicationEmailBatch::whereKey($id)->whereNull('sent_at')->lockForUpdate()->first();
                if ($batch === null) {
                    return 0;
                }
                $batch->forceFill(['sent_at' => now()])->save();
                $user = User::where('id', $batch->user_id)->where('status', 'active')->first();
                $posting = Posting::with('organisation')->find($batch->posting_id);
                if ($batch->applications === 0 || $user === null || $posting === null
                    || ! $this->stillRecipient($user, $posting->organisation, $posting)) {
                    return 0;
                }
                $n = $batch->applications;
                Notification::send($user, new OpportunityNotice('new_applications', 'employer',
                    "{$n} more ".($n === 1 ? 'application' : 'applications')." for {$posting->title}",
                    ["{$posting->title} received {$n} more ".($n === 1 ? 'application' : 'applications').' in the last hour.', 'Open the applications on YTP to review them.'],
                    self::applicationsPath($posting), channels: ['mail']));

                return 1;
            });
        }

        return $sent;
    }

    /** Still an owner or the posting's creator, and still wanting each application. */
    private function stillRecipient(User $user, Organisation $organisation, Posting $posting): bool
    {
        return $this->notifier->organisationRecipients($organisation, $posting)->contains('id', $user->id)
            && EmployerNoticePreference::modeFor($user->id, $organisation->id) === EmployerNoticePreference::INSTANT;
    }

    public function setMode(User $user, Organisation $organisation, string $mode): string
    {
        $current = EmployerNoticePreference::modeFor($user->id, $organisation->id);
        if ($current !== $mode) {
            // Keyed by person and organisation (an upsert, since the model has a two-column key).
            DB::table('employer_notice_preferences')->upsert(
                [['user_id' => $user->id, 'organisation_id' => $organisation->id, 'mode' => $mode, 'created_at' => now(), 'updated_at' => now()]],
                ['user_id', 'organisation_id'], ['mode', 'updated_at']);
            $this->audit->record('organisation.notice_preference_changed', $user, metadata: ['organisation_id' => $organisation->id, 'mode' => $mode]);
        }

        return $mode;
    }

    public static function applicationsPath(Posting $posting): string
    {
        return "/app/employer/organisations/{$posting->organisation_id}/postings/{$posting->id}/applications";
    }
}
