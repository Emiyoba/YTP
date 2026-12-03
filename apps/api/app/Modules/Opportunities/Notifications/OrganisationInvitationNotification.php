<?php

namespace App\Modules\Opportunities\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells someone they were invited to an organisation. Nothing in the email grants access: they sign in to accept. */
class OrganisationInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $organisationName,
        public readonly string $inviterName,
        public readonly string $role,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $role = $this->role === 'owner' ? 'an owner' : 'a recruiter';

        return (new MailMessage)
            ->subject("You have been invited to join {$this->organisationName} on the Youth Talent Portal")
            ->line("{$this->inviterName} invited you to join {$this->organisationName} as {$role}.")
            ->line('Sign in with this email address to accept or decline. The invitation expires in 14 days.')
            ->action('Sign in to the Youth Talent Portal', rtrim((string) config('app.frontend_url'), '/').'/login?next=/app/employer')
            ->line('You need the Employer role to join. If you do not have it yet, you can apply for it in your account settings.')
            ->line('If you were not expecting this invitation, you can ignore this email.');
    }
}
