<?php

namespace App\Modules\Opportunities\Notifications;

use App\Modules\Opportunities\Models\JobAlertPreference;
use Illuminate\Notifications\Messages\MailMessage;
use Symfony\Component\Mime\Email;

/**
 * A job alert or recommended opportunity (M3.9.1, D-128 J1, J3; M3.10, D-134 T3, T6). Shown in the
 * person's Talent list; emailed only when the person wants that kind of email (job alert emails are on
 * unless turned off; recommendation emails are off until turned on) and the sender asked for email (the
 * daily email limit may hold it back). Every email carries a one-click link, also as the
 * List-Unsubscribe header, that stops job alert and recommendation emails without signing in.
 */
class JobAlertNotice extends OpportunityNotice
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $settings = JobAlertPreference::settings((string) $notifiable->getKey());
        $email = $this->kind === 'recommendation' ? $settings['recommendations_email'] : $settings['email_enabled'];
        // The morning summary of held-back emails carries recommendations and alerts together.
        if ($this->kind === 'job_alert_summary') {
            $email = $settings['email_enabled'] || $settings['recommendations_email'];
        }

        return array_values(array_filter($this->channels, fn (string $c) => $c !== 'mail' || $email));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $front = rtrim((string) config('app.frontend_url'), '/');
        $unsubscribe = $front.'/job-alerts/unsubscribe?token='.JobAlertPreference::for((string) $notifiable->getKey())->unsubscribe_token;
        $mail = (new MailMessage)->subject($this->subject);
        foreach ($this->lines as $line) {
            $mail->line($line);
        }
        $why = $this->kind === 'recommendation'
            ? 'You receive this email because you asked YTP to email opportunities that match your Talent Profile.'
            : 'You receive this email because you turned on job alerts on the Youth Talent Portal.';

        return $mail->action('See the opportunities', $front.$this->path)
            ->line($why)
            ->line("Stop these emails: {$unsubscribe}")
            ->withSymfonyMessage(fn (Email $message) => $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$unsubscribe}>"));
    }
}
