<?php

use App\Jobs\QueueHeartbeat;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new QueueHeartbeat)->everyTwoMinutes();
// withoutOverlapping() always with minutes, longer than the job can take: the lock is in the database, so after a crash or a
// reboot in the middle of a run nothing takes it away before that time (24 hours without a number).
Schedule::command('abuse:scan --since=2h')->hourly()->withoutOverlapping(120);
Schedule::command('abuse:scan --full --purge')->dailyAt('04:10')->withoutOverlapping(360);
Schedule::command('privacy:prune')->dailyAt('03:30')->withoutOverlapping(120);
Schedule::command('bio:webhooks:retry')->everyMinute()->withoutOverlapping(10); // at most 50 deliveries of 5 seconds
Schedule::command('abuse:feeds')->dailyAt('02:15')->withoutOverlapping(60); // hop/safety threat feeds
// Only reports until bio.sweep_uploads is on. Before the full scan, after the pruning of old versions.
Schedule::command('bio:uploads:sweep')->dailyAt('03:45')->withoutOverlapping(240);
