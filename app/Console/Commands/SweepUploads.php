<?php

namespace App\Console\Commands;

use App\Support\BioLimits;
use App\Support\UnusedUploads;
use Hop\Bio\Support\UploadLedger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Reports uploaded files no page, block or version names any more, also those of accounts the hub deleted. It removes them
 * only while bio.sweep_uploads is on (Imperium, or BIO_SWEEP_UPLOADS); the full list is in storage/app/private.
 */
class SweepUploads extends Command
{
    public const REPORT = 'bio-uploads-report.txt';

    protected $signature = 'bio:uploads:sweep {--force : Remove also when more than half of all files look unused}';

    protected $description = 'Report uploaded files nothing refers to, and remove them when bio.sweep_uploads is on';

    public function handle(): int
    {
        try {
            $found = UnusedUploads::find();
            $trash = UnusedUploads::tidyTrash($found['trash'], $found['used']);
            UnusedUploads::reconcile($found['unused']);
        } catch (\Throwable $e) {
            report($e);
            $this->error('Nothing removed, because not everything could be read: '.$e->getMessage());

            return self::FAILURE;
        }
        $unused = $found['unused'];
        $delete = BioLimits::get('bio.sweep_uploads');
        // Half of all files at once points to a problem (another database, a restored copy), not to people tidying up.
        $tooMany = count($unused) > 20 && count($unused) * 2 > $found['files'];
        if ($delete && $tooMany && ! $this->option('force')) {
            $delete = false;
            $this->warn('More than half of all files look unused. Nothing removed: read the report first, then run this with --force.');
        }
        $removed = 0;
        $lines = [];
        foreach ($unused as $path => $bytes) {
            $gone = $delete && UnusedUploads::remove($path);
            if ($gone) {
                UploadLedger::forget($path);
                $removed++;
            }
            $lines[] = implode("\t", [$path, $bytes, $gone ? 'removed' : 'unused']);
        }
        $summary = sprintf('%d files (%s MB), %d unused (%s MB), %d removed, %d younger than %d hours, %d with a name BioHop does not give, %d put back, %d deleted from the trash',
            $found['files'], UploadLedger::mb($found['bytes']), count($unused), UploadLedger::mb(array_sum($unused)), $removed,
            $found['young'], UnusedUploads::MIN_AGE_HOURS, $found['unknown'], $trash['restored'], $trash['gone']);
        Storage::disk('local')->put(self::REPORT, now()->toIso8601String()."\n".$summary."\n\n".implode("\n", $lines)."\n");
        DB::table('bio_settings')->updateOrInsert(['key' => 'uploads.report'], [
            'value' => json_encode(['at' => now()->toDateString(), 'unused' => count($unused), 'bytes' => array_sum($unused), 'removed' => $removed]), 'updated_at' => now(), 'created_at' => now(),
        ]);
        $this->info($summary);
        $this->line('Full list: '.Storage::disk('local')->path(self::REPORT));
        $unused !== [] && Log::info('bio:uploads:sweep '.$summary);

        return self::SUCCESS;
    }

    /** The last result in one line, for the settings list in Imperium. */
    public static function lastReport(): string
    {
        $last = json_decode((string) DB::table('bio_settings')->where('key', 'uploads.report')->value('value'), true);

        return $last ? sprintf('Laporan terakhir (%s): %d berkas tidak dipakai, %s MB, %d dihapus.', $last['at'], $last['unused'], UploadLedger::mb((int) $last['bytes']), $last['removed']) : 'Belum ada laporan.';
    }
}
