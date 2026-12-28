<?php

use App\Console\Commands\UpdateGeoLite;
use App\Jobs\QueueHeartbeat;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new QueueHeartbeat)->everyTwoMinutes();
// Jobs that were waiting in the queue all HOP apps used to share, after an update from a version that still used it.
Schedule::command('queue:claim')->everyTenMinutes()->withoutOverlapping(10);
// withoutOverlapping() always with minutes, longer than the job can take: the lock is in the database, so after a crash or a
// reboot in the middle of a run nothing takes it away before that time (24 hours without a number).
Schedule::command('abuse:scan --since=2h')->hourly()->withoutOverlapping(120);
Schedule::command('abuse:scan --full --purge')->dailyAt('04:10')->withoutOverlapping(360);
Schedule::command('privacy:prune')->dailyAt('03:30')->withoutOverlapping(120);
Schedule::command('bio:webhooks:retry')->everyMinute()->withoutOverlapping(10); // at most 50 deliveries of 5 seconds
// Where visitors are, when Cloudflare does not say it. A new install has no file yet and gets one within the hour.
Schedule::command('geolite:update')->weeklyOn(1, '02:30')->when(fn () => UpdateGeoLite::wanted())->withoutOverlapping(60);
Schedule::command('geolite:update')->hourlyAt(20)->when(fn () => UpdateGeoLite::wanted() && ! is_file((string) config('services.geolite.city_db')))->withoutOverlapping(60);
Schedule::command('abuse:feeds')->dailyAt('02:15')->withoutOverlapping(60); // hop/safety threat feeds
// Only reports until bio.sweep_uploads is on. Before the full scan, after the pruning of old versions.
Schedule::command('bio:uploads:sweep')->dailyAt('03:45')->withoutOverlapping(240);
