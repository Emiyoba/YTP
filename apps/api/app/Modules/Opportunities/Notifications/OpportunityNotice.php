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
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $workspace,
        public readonly string $subject,
        public readonly array $lines,
        public readonly string $path,
        public readonly ?string $key = null,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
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
        ], fn ($v) => $v !== null);
    }
}
