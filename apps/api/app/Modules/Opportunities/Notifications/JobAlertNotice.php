<?php

namespace App\Modules\Opportunities\Notifications;

use App\Modules\Opportunities\Models\JobAlertPreference;
use Illuminate\Notifications\Messages\MailMessage;
use Symfony\Component\Mime\Email;

/**
 * The daily job alert (M3.9.1, D-128 J1, J3): always in the person's Talent list; also by email unless
 * they turned job-alert emails off. Every email carries a one-click unsubscribe link (also as the
 * List-Unsubscribe header), which needs no sign-in.
 */
class JobAlertNotice extends OpportunityNotice
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $preference = JobAlertPreference::find($notifiable->getKey());

        return $preference === null || $preference->email_enabled ? ['mail', 'database'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $front = rtrim((string) config('app.frontend_url'), '/');
        $unsubscribe = $front.'/job-alerts/unsubscribe?token='.JobAlertPreference::for($notifiable->getKey())->unsubscribe_token;
        $mail = (new MailMessage)->subject($this->subject);
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action('See the opportunities', $front.$this->path)
            ->line('You receive this email because you turned on job alerts for a saved search on the Youth Talent Portal.')
            ->line("Stop job alert emails: {$unsubscribe}")
            ->withSymfonyMessage(fn (Email $message) => $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$unsubscribe}>"));
    }
}
