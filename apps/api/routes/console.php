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
