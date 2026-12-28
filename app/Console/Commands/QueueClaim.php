<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The hub, LinkHop and BioHop share one `jobs` table and once all used the queue "default". Each has its own queue now.
 * This moves what BioHop still has waiting in the old one, and nothing else: working that queue off here would take the
 * jobs of the other apps too. Can be run again.
 */
class QueueClaim extends Command
{
    protected $signature = 'queue:claim {from=default : The queue this app used before}';

    protected $description = "Move this app's waiting jobs from the queue the HOP apps used to share to its own";

    public function handle(): int
    {
        $from = (string) $this->argument('from');
        $connection = (string) config('queue.default');
        $config = (array) config("queue.connections.{$connection}");
        $own = (string) ($config['queue'] ?? $from);
        if ($own === $from || ! in_array($config['driver'] ?? '', ['database', 'redis'], true)) {
            $this->info('Nothing to move.');

            return self::SUCCESS;
        }
        if ($config['driver'] === 'redis') {
            // Redis keys carry the name of the app, so everything in there is BioHop's: work it off.
            return $this->call('queue:work', ['connection' => $connection, '--queue' => $from, '--stop-when-empty' => true, '--max-time' => 60, '--tries' => 3]);
        }
        // The jobs with a class of their own (Hop\Bio\…, a backslash is two in JSON). The heartbeat has the same class in
        // every app and comes again every two minutes. A job a worker holds is left to it, unless that worker is long gone.
        $moved = DB::connection($config['connection'] ?? null)->table($config['table'])->where('queue', $from)
            ->where(fn ($q) => $q->whereNull('reserved_at')->orWhere('reserved_at', '<', now()->subSeconds((int) $config['retry_after'])->timestamp))
            ->whereLike('payload', '%"displayName":"Hop__Bio__%')
            ->update(['queue' => $own, 'reserved_at' => null]);
        $this->info("Moved {$moved} waiting jobs from the queue {$from} to {$own}.");

        return self::SUCCESS;
    }
}
