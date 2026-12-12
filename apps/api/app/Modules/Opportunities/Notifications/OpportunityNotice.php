<?php

namespace App\Modules\Opportunities\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One notice about jobs and internships (M3.8, D-113): sent by email and kept in the person's
 * notification list for one workspace. Sent only after the change that caused it is committed.
 * Emails never carry personal data beyond what the recipient may already see, and link into YTP
 * (signing in is needed to see more).
 */
class OpportunityNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $kind  what happened (for example application_received)
     * @param  string  $workspace  talent or employer
     * @param  list<string>  $lines  the email's paragraphs; the first one is the list entry's text
     * @param  string  $path  where it leads inside YTP
     * @param  ?string  $key  for reminders: one notice per key and person
     * @param  list<string>  $channels  mail and database by default (M3.10: one of them for grouped notices)
     * @param  array<string, scalar>  $extra  more data kept with the list entry (M3.10: posting_id, count)
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $workspace,
        public readonly string $subject,
        public readonly array $lines,
        public readonly string $path,
        public readonly ?string $key = null,
        public readonly array $channels = ['mail', 'database'],
        public readonly array $extra = [],
    ) {
        $this->afterCommit();
    }

    /**
     * Per-workspace channel filters, registered at boot by the module that owns the workspace (M7.8a: the
     * mentorship email preferences). Not serialised with the notice.
     *
     * @var array<string, callable(object, string, list<string>): list<string>>
     */
    public static array $channelFilters = [];

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $filter = self::$channelFilters[$this->workspace] ?? null;

        return $filter === null ? $this->channels : $filter($notifiable, $this->kind, $this->channels);
    }

    /**
     * The list entry is written at once (after commit), so the "already sent" check for reminders
     * sees it even if the daily round runs again straight away; the email stays queued.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject);
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action('Open the Youth Talent Portal', rtrim((string) config('app.frontend_url'), '/').$this->path)
            ->line('You receive this email because of your activity on the Youth Talent Portal. You can also see it in your notifications.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return array_filter([
            'kind' => $this->kind,
            'workspace' => $this->workspace,
            'title' => $this->subject,
            'body' => $this->lines[0] ?? '',
            'link' => $this->path,
            'key' => $this->key,
        ] + $this->extra, fn ($v) => $v !== null);
    }
}
