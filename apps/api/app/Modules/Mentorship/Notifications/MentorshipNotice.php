<?php

namespace App\Modules\Mentorship\Notifications;

use App\Modules\Opportunities\Notifications\OpportunityNotice;

/**
 * Makes a mentorship notice (M7.8a, M7_8_PLAN §4.2, D-189): an `OpportunityNotice` in the `mentorship`
 * workspace, kept in the person's mentorship notification list and emailed unless they turned off email for
 * its group (Q3; the filter is registered by the MentorshipServiceProvider). Emails never carry a meeting
 * link, a file or message text, and lead into YTP.
 */
final class MentorshipNotice
{
    /**
     * @param  list<string>  $lines
     * @param  array<string, scalar>  $extra  for example session_id, kept with the list entry
     */
    public static function make(string $kind, string $subject, array $lines, string $path, ?string $key = null, array $extra = []): OpportunityNotice
    {
        return new OpportunityNotice($kind, 'mentorship', $subject, $lines, $path, $key, ['mail', 'database'], $extra);
    }

    /**
     * A mentorship list entry without email (M7.8b: a new message when the conversation was emailed about
     * in the last 6 hours, Q10).
     *
     * @param  list<string>  $lines
     * @param  array<string, scalar>  $extra
     */
    public static function listOnly(string $kind, string $subject, array $lines, string $path, array $extra = []): OpportunityNotice
    {
        return new OpportunityNotice($kind, 'mentorship', $subject, $lines, $path, null, ['database'], $extra);
    }

    /**
     * An organisation-side list entry without email (Q14), in the Employer workspace.
     *
     * @param  list<string>  $lines
     */
    public static function employerListOnly(string $kind, string $subject, array $lines, string $path): OpportunityNotice
    {
        return new OpportunityNotice($kind, 'employer', $subject, $lines, $path, channels: ['database']);
    }
}
