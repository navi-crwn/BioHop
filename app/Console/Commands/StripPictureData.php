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
 * --apply; a second run finds nothing left to do.
 */
class StripPictureData extends Command
{
    protected $signature = 'bio:strip-picture-data {--apply : Write the changes (without it, only report)}';

    protected $description = 'Remove the GPS position and camera data from pictures that are already uploaded';

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $apply = (bool) $this->option('apply');
        $changed = [];
        $files = 0;
        foreach ([...array_keys(ImageOptimizer::EDGE), 'qr-logos'] as $dir) {
            foreach ($disk->files($dir) as $path) {
                if (! preg_match('/\.(jpe?g|png|gif|webp)$/i', $path)) {
                    continue;
                }
                $files++;
                $bytes = (string) $disk->get($path);
                $clean = PictureData::strip($bytes);
                if ($clean === null) {
                    $this->warn("{$path}: not a picture this can read, left as it is");
                } elseif ($clean !== $bytes) {
                    if ($apply && ! $disk->put($path, $clean)) {
                        $this->error("{$path}: could not be written");

                        return self::FAILURE;
                    }
                    $changed[] = $path;
                    $this->line($path);
                }
            }
        }
        if ($apply) {
            EdgeCache::purgeFiles($changed);
        }
        $this->info(sprintf('%d of %d pictures %s', count($changed), $files, $apply ? 'cleaned' : 'carry such data (dry run: add --apply to take it out)'));

        return self::SUCCESS;
    }
}
