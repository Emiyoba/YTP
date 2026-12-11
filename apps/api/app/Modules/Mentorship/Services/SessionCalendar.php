<?php

namespace App\Modules\Mentorship\Services;

use App\Modules\Mentorship\Models\MentorshipSession as Session;

/**
 * The calendar file for a session (M7_PLAN §4.15, M7.5a §4.4, D-161): title, start and end in UTC, a stable
 * UID and a sequence that rises with each reschedule, and a link to the session page on YTP. It never
 * contains the meeting link.
 */
class SessionCalendar
{
    public function ics(Session $session): string
    {
        $page = rtrim((string) config('app.frontend_url'), '/')."/app/mentorship/sessions/{$session->id}";
        $cancelled = $session->status === Session::CANCELLED;
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Youth Talent Portal//Mentorship//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            "UID:mentorship-session-{$session->id}@ytp",
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$session->starts_at->copy()->utc()->format('Ymd\THis\Z'),
            'DTEND:'.$session->ends_at->copy()->utc()->format('Ymd\THis\Z'),
            'SEQUENCE:'.$session->sequence,
            'STATUS:'.($cancelled ? 'CANCELLED' : 'CONFIRMED'),
            'SUMMARY:'.$this->escape('YTP mentorship: '.$session->title),
            'DESCRIPTION:'.$this->escape("Online mentorship session on the Youth Talent Portal. Open YTP to see the meeting link: {$page}"),
            'URL:'.$page,
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(fn (string $line) => $this->fold($line), $lines))."\r\n";
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $text);
    }

    /** Lines longer than 75 octets are folded (RFC 5545 §3.1). */
    private function fold(string $line): string
    {
        $out = '';
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $out .= substr($line, 0, $cut)."\r\n ";
            $line = substr($line, $cut);
        }

        return $out.$line;
    }
}
