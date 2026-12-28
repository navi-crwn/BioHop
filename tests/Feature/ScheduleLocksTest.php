<?php

use Illuminate\Console\Scheduling\Schedule;

/* A lock without minutes lasts 24 hours, and it is in the database: a reboot in the middle of a run switched the job off for a day. */
test('every scheduled command has a lock that ends in time', function () {
    $commands = collect(app(Schedule::class)->events())->filter(fn ($event) => $event->command !== null);
    expect($commands)->toHaveCount(9);
    foreach ($commands as $event) {
        expect($event->withoutOverlapping)->toBeTrue($event->command)->and($event->expiresAt)->toBeLessThanOrEqual(360);
        if ($event->expression === '* * * * *') {
            expect($event->expiresAt)->toBeLessThanOrEqual(10);
        }
    }
});
