<?php

namespace App\Console\Commands;

use Hop\Bio\Support\EdgeCache;
use Hop\Bio\Support\ImageOptimizer;
use Hop\Bio\Support\PictureData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Takes the GPS position, the camera and other notes out of the pictures that were uploaded before new uploads lost them.
 * The files keep their name, their quality and their format, so nothing that points at them changes. Dry run unless
 * --apply. It can be stopped and started again: every file is replaced in one step, the copies at Cloudflare are
 * purged along the way, and the next run goes on with what is left.
 */
class StripPictureData extends Command
{
    protected $signature = 'bio:strip-picture-data {--apply : Write the changes (without it, only report)}';

    protected $description = 'Remove the GPS position and camera data from pictures that are already uploaded';

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $apply = (bool) $this->option('apply');
        $changed = $files = 0;
        $purge = [];
        $stop = false;
        $this->trap(fn () => [SIGINT, SIGTERM], function () use (&$stop) {
            $stop = true;
        });
        foreach ([...array_keys(ImageOptimizer::EDGE), 'qr-logos'] as $dir) {
            foreach ($disk->files($dir) as $path) {
                if ($stop) {
                    break 2;
                }
                if (! preg_match('/\.(jpe?g|png|gif|webp)$/i', $path)) {
                    continue;
                }
                $files++;
                $bytes = (string) $disk->get($path);
                $clean = PictureData::strip($bytes);
                if ($clean === null) {
                    $this->warn("{$path}: not a picture this can read, left as it is");
                } elseif ($clean !== $bytes) {
                    // Written next to it and then renamed: a stop halfway never leaves half a picture.
                    if ($apply && ! ($disk->put($path.'.part', $clean) && $disk->move($path.'.part', $path))) {
                        $disk->delete($path.'.part');
                        EdgeCache::purgeFiles($purge);
                        $this->error("{$path}: could not be written");

                        return self::FAILURE;
                    }
                    $changed++;
                    $this->line($path);
                    if ($apply) {
                        $purge[] = $path;
                    }
                    if (count($purge) >= 10) {
                        EdgeCache::purgeFiles($purge);
                        $purge = [];
                    }
                }
            }
        }
        EdgeCache::purgeFiles($purge);
        $this->info(sprintf('%d of %d pictures %s', $changed, $files, $apply ? 'cleaned' : 'carry such data (dry run: add --apply to take it out)'));

        if ($stop) {
            $this->warn('Stopped before the end. Run it again to go on with the rest.');
        }

        return self::SUCCESS;
    }
}
