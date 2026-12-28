<?php

use App\Jobs\QueueHeartbeat;
use Hop\Bio\Jobs\PurgeEdgeCache;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
| The hub, LinkHop and BioHop share one jobs table. With one queue name a worker took the jobs of the other apps, which it
| cannot read: BioHop's worker took the hub's messages to the other apps, and they were lost.
*/

beforeEach(fn () => config(['queue.default' => 'database']));

/** A job as another app leaves it in the shared table. */
function jobOfAnotherApp(string $class): int
{
    return DB::table('jobs')->insertGetId(['queue' => 'default', 'attempts' => 0, 'reserved_at' => null, 'available_at' => time(), 'created_at' => time(),
        'payload' => json_encode(['uuid' => 'x', 'displayName' => $class, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => ['commandName' => $class, 'command' => 'O:0:{}']])]);
}

test('jobs go to the queue of this app, and its worker leaves the others alone', function () {
    $theirs = jobOfAnotherApp('App\\Jobs\\SendHopEvent');
    QueueHeartbeat::dispatch();
    expect(DB::table('jobs')->orderBy('id')->pluck('queue')->all())->toBe(['default', 'biohop'])
        ->and((include config_path('queue.php'))['connections']['redis']['queue'])->toBe('biohop');

    $this->artisan('queue:work', ['--stop-when-empty' => true, '--memory' => 2048])->assertSuccessful();
    expect(DB::table('jobs')->get(['id', 'attempts'])->map(fn ($j) => (array) $j)->all())->toBe([['id' => $theirs, 'attempts' => 0]])
        ->and(cache('queue:heartbeat'))->not->toBeNull()->and(DB::table('failed_jobs')->count())->toBe(0);
});

test('what waits in the old shared queue is taken over, and the jobs of the other apps stay where they are', function () {
    Http::fake();
    $theirs = [jobOfAnotherApp('App\\Jobs\\SendHopEvent'), jobOfAnotherApp('App\\Jobs\\LogLinkClick'), jobOfAnotherApp('App\\Mail\\HopBioNews')];
    PurgeEdgeCache::dispatch(['https://bio.test/a'])->onQueue('default');
    $held = DB::table('jobs')->insertGetId(['reserved_at' => time(), 'id' => null] + (array) DB::table('jobs')->latest('id')->first());

    $this->artisan('queue:claim')->expectsOutputToContain('Moved 1 waiting jobs from the queue default to biohop.')->assertSuccessful();
    expect(DB::table('jobs')->where('queue', 'default')->pluck('id')->all())->toBe([...$theirs, $held]);
    $this->artisan('queue:claim')->expectsOutputToContain('Moved 0 waiting jobs')->assertSuccessful();

    $this->travel(5)->minutes(); // the worker that held one is gone
    $this->artisan('queue:claim')->expectsOutputToContain('Moved 1 waiting jobs')->assertSuccessful();
});

test('with the old queue name in .env there is nothing to move', function () {
    config(['queue.connections.database.queue' => 'default']);
    PurgeEdgeCache::dispatch(['https://bio.test/a']);
    $this->artisan('queue:claim')->expectsOutputToContain('Nothing to move')->assertSuccessful();
    expect(DB::table('jobs')->pluck('queue')->all())->toBe(['default']);
});

test('the installer and the updater give the app its own queue', function () {
    expect(file_get_contents(base_path('.env.example')))->toContain("\nDB_QUEUE=biohop\n")
        ->and(file_get_contents(base_path('install.sh')))->toContain('set_env .env DB_QUEUE biohop')
        ->and(file_get_contents(base_path('update.sh')))->toContain('set_env .env DB_QUEUE biohop')->toContain('artisan queue:claim')
        ->and(collect(app(Schedule::class)->events())->pluck('command')->filter(fn ($c) => str_contains((string) $c, 'queue:claim')))->toHaveCount(1);
});

test('the built-in server passes on the upload limits that start.sh gives it', function () {
    expect(ServeCommand::$passthroughVariables)->toContain('PHP_INI_SCAN_DIR');
});
