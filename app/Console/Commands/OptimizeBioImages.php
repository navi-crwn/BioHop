<?php

namespace App\Console\Commands;

use Hop\Bio\Support\BioUploads;
use Hop\Bio\Support\ImageOptimizer;
use Hop\Bio\Support\UploadLedger;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Shrinks the pictures uploaded before the optimizer existed: PNG and JPEG files in avatars/, bio-images/,
 * bio-thumbnails/ and bio-icons/ become WebP at the size the page can show, and every place that points to the
 * old file (pages, blocks, versions, in plain text and JSON) is updated. Dry run unless --apply. Favicons stay PNG.
 */
class OptimizeBioImages extends Command
{
    protected $signature = 'bio:optimize-images {--apply : Write the changes (without it, only report)} {--min=30 : Skip files smaller than this many KB}';

    protected $description = 'Convert old uploaded pictures to small WebP files and update what refers to them';

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $apply = (bool) $this->option('apply');
        $min = (int) $this->option('min') * 1024;
        $favicons = DB::table('bio_pages')->whereNotNull('favicon')->pluck('favicon')->flatMap(fn ($f) => BioUploads::named($f))->all();
        $columns = array_combine(BioUploads::TABLES, array_map(BioUploads::textColumns(...), BioUploads::TABLES));
        $before = $after = $files = 0;
        foreach (array_keys(ImageOptimizer::EDGE) as $dir) {
            foreach ($disk->files($dir) as $path) {
                if (! preg_match('/\.(png|jpe?g)$/i', $path) || in_array($path, $favicons, true) || $disk->size($path) < $min) {
                    continue;
                }
                // Named nowhere: a picture just uploaded in an editor that has not saved yet. Not ours to replace.
                if (! BioUploads::isUsed($path)) {
                    continue;
                }
                $size = $disk->size($path);
                try {
                    $file = new UploadedFile($disk->path($path), basename($path), null, null, true);
                    $new = ImageOptimizer::store($file, $dir);
                } catch (\Throwable $e) {
                    $this->warn("skip {$path}: ".$e->getMessage());

                    continue;
                }
                $newSize = $disk->size($new);
                if ($new === $path || $newSize >= $size) {
                    $disk->delete($new === $path ? [] : [$new]);

                    continue;
                }
                $files++;
                $before += $size;
                $after += $newSize;
                $this->line(sprintf('%-48s %7.0f KB -> %6.0f KB', $path, $size / 1024, $newSize / 1024));
                if (! $apply) {
                    $disk->delete($new);

                    continue;
                }
                // plain paths, and the form JSON columns use (slashes escaped)
                DB::transaction(function () use ($path, $new, $columns) {
                    foreach ([[$path, $new], [str_replace('/', '\\/', $path), str_replace('/', '\\/', $new)]] as [$from, $to]) {
                        foreach ($columns as $table => $names) {
                            foreach ($names as $col) {
                                // INSTR, not LIKE: MariaDB reads the backslash of a JSON slash in a LIKE pattern as its escape sign
                                DB::update("UPDATE {$table} SET {$col} = REPLACE({$col}, ?, ?) WHERE INSTR({$col}, ?) > 0", [$from, $to, $from]);
                            }
                        }
                    }
                    // An editor that is open still holds the old name: a newer page makes it ask for a reload, not save over this.
                    $name = '%'.basename($new).'%';
                    DB::table('bio_pages')->where(fn ($q) => $q->whereAny($columns['bio_pages'], 'like', $name)
                        ->orWhereIn('id', DB::table('bio_links')->whereAny($columns['bio_links'], 'like', $name)->select('bio_page_id')))
                        ->update(['updated_at' => now()]);
                });
                UploadLedger::replaced($path, $new);
                BioUploads::deleteIfUnused($path);
            }
        }
        $this->info(sprintf('%d pictures, %.1f MB -> %.1f MB%s', $files, $before / 1048576, $after / 1048576, $apply ? '' : ' (dry run: add --apply to write it)'));

        return self::SUCCESS;
    }
}
