<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Checkpoint 4.3 (rule 16, D-075 item 13): release delayed identity notices whose
| 30-day review deadline has passed. Idempotent; one server; never overlapping.
| Run by the `scheduler` service (php artisan schedule:work).
*/
Schedule::command('ytp:release-overdue-identity-notices')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

/*
| M2 Stage 6 (D-088): keep document scans moving and remove stored files that are
| no longer needed. Never marks anything clean; never deletes a document row.
*/
Schedule::command('ytp:documents-requeue-stale')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('ytp:documents-purge-orphans')->dailyAt('03:15')->withoutOverlapping()->onOneServer();
Schedule::command('ytp:documents-expire-failed')->dailyAt('03:30')->withoutOverlapping()->onOneServer();

/*
| M3.2 (D-104): organisation verifications last 12 months.
*/
Schedule::command('ytp:organisations-expire-verifications')->dailyAt('03:45')->withoutOverlapping()->onOneServer();

/*
| M3.3 (D-105): postings close at their closing date (no applications after it).
*/
Schedule::command('ytp:postings-close-past')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

/*
| M3.5 (D-107): applications are anonymised 12 months after their posting closed, unless selected.
*/
Schedule::command('ytp:applications-anonymise')->dailyAt('04:00')->withoutOverlapping()->onOneServer();

/*
| M3.8 (D-113): the daily notices to organisations (new-application digests, postings closing soon,
| verifications expiring soon), each reminder sent once.
*/
Schedule::command('ytp:opportunity-reminders')->dailyAt('07:00')->timezone('Africa/Lusaka')->withoutOverlapping()->onOneServer();

/*
| M3.9.1 (D-128 J1): the daily job alerts, one notice per person with every new match.
*/
Schedule::command('ytp:job-alerts')->dailyAt('07:30')->timezone('Africa/Lusaka')->withoutOverlapping()->onOneServer();

/*
| M3.10 (D-134): postings that became public without being matched (an opening date, or a lost queued
| job) get their alerts and recommendations; grouped new-application emails for hours that have ended.
*/
Schedule::command('ytp:opportunity-matches')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('ytp:application-emails')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

/*
| M4.2 (D-118): pending payments past their expiry time are verified once more, then expired (F12).
*/
Schedule::command('ytp:expire-payments')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

/*
| M4.4 (D-120): successful payments whose delivery did not happen straight away (the queued job
| failed or never ran) are delivered by this sweep. Delivery is idempotent.
*/
Schedule::command('ytp:payments-fulfil')->everyMinute()->withoutOverlapping()->onOneServer();

/*
| M4.5 (D-121): daily reconciliation of payments, credits and refunds. Reads only; findings are
| listed for finance staff, and repairs go through refunds or two-person adjustments.
*/
Schedule::command('ytp:finance-reconcile')->dailyAt('04:15')->withoutOverlapping()->onOneServer();

/*
| M5a (D-139): allowance notices, 14 days before a higher limit ends and on the day it ends.
*/
Schedule::command('ytp:entitlement-notices')->dailyAt('07:15')->timezone('Africa/Lusaka')->withoutOverlapping()->onOneServer();

/*
| M7.3 (J4, D-151): mentor affiliation invitations expire after 14 days.
*/
Schedule::command('ytp:mentor-affiliations-expire')->dailyAt('04:30')->timezone('Africa/Lusaka')->withoutOverlapping()->onOneServer();

/*
| M7.4 (H13, K2, D-156): mentorship requests expire after their 7-day wait; lapsed organisation offers
| go back to the coordinators.
*/
Schedule::command('ytp:mentorship-requests-expire')->dailyAt('04:35')->timezone('Africa/Lusaka')->withoutOverlapping()->onOneServer();

/*
| M7.5a (L7, D-161): proposals not confirmed before they begin lapse, and each scheduled session gets one
| reminder about 24 hours before it starts (email only, never the meeting link).
*/
Schedule::command('ytp:mentorship-sessions')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

/*
| M7.7a (D-179, P5, P8): programmes move along their dates in Africa/Lusaka; unconfirmed places and unanswered
| programme offers lapse after 7 days.
*/
Schedule::command('ytp:mentorship-programmes')->dailyAt('00:20')->timezone('Africa/Lusaka')->withoutOverlapping()->onOneServer();

/*
| M7.8a (M7_8_PLAN Q4, D-189): the morning mentorship reminders (action items and milestones due or overdue,
| milestones waiting for the mentee's confirmation, agreements and programme places waiting for an answer),
| once each; failed-email records older than 180 days are removed.
*/
Schedule::command('ytp:mentorship-reminders')->dailyAt('07:00')->timezone('Africa/Lusaka')->withoutOverlapping()->onOneServer();

/*
| M7.9b (M7_9_PLAN T12, T13, D-202): quiet mentorships are nudged and flagged, check-ins are sent every 28 days
| (a setting) and unanswered ones close after 14 days.
*/
Schedule::command('ytp:mentorship-monitoring')->dailyAt('07:30')->timezone('Africa/Lusaka')->withoutOverlapping()->onOneServer();

/*
| M8.6 (D-243 A10): 90 days after a provider leaves, its learners' active enrolments end. Records are kept.
| M8.9 (D-258 S4, S14): the same run ends cohort invitations past their 30 days and clears addresses 90 days after.
*/
Schedule::command('ytp:learning-expire-enrolments')->dailyAt('03:45')->withoutOverlapping()->onOneServer();
