<?php

namespace App\Support;

use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\BioUploads;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Finds uploaded files nothing refers to. A file left behind costs a little space, a wrongly deleted one breaks somebody's
 * page, so every doubt keeps the file: a name BioHop does not give, an age under 48 hours, a table that cannot be read.
 *
 * "Refers to" is not a list of fields. The random part of the file name is looked for in every text column of the database
 * (pages, blocks, versions, CSS, HTML, short links, notices, accounts), whatever is written around it: a path, a full
 * address, escaped JSON or a URL-encoded value.
 */
final class UnusedUploads
{
    public const MIN_AGE_HOURS = 48;

    /** Removed files wait here (private disk) before they are gone for good, and return when something names them again. */
    public const TRASH = 'bio-trash';

    public const TRASH_DAYS = 14;

    /** The names BioHop gives: 40 random characters, or 13 hex digits for QR logos sent with the page. Others are kept. */
    private const NAME = '/^([A-Za-z0-9]{40}|[0-9a-f]{13})\.(webp|png|jpe?g|gif|svg|bmp|avif|mp3|m4a|ogg|wav|pdf)$/i';

    /** Tables that only repeat or log what others hold. */
    private const SKIP_TABLES = '/^(cache|cache_locks|sessions|migrations|bio_uploads|hop_audit|password_reset_tokens)$|(^|_)(clicks|visits)$/';

    /**
     * @return array{files: int, bytes: int, young: int, unknown: int, unused: array<string, int>, trash: list<string>, used: array<string, true>}
     *
     * @throws \Throwable when anything cannot be read: then nothing may be removed
     */
    public static function find(): array
    {
        $disk = Storage::disk('public');
        $out = ['files' => 0, 'bytes' => 0, 'young' => 0, 'unknown' => 0, 'unused' => [], 'trash' => [], 'used' => []];
        $known = [];
        foreach (BioUploads::DIRS as $directory) {
            foreach ($disk->files($directory) as $path) {
                $size = (int) $disk->size($path);
                $out['files']++;
                $out['bytes'] += $size;
                if (self::stem($path) === null) {
                    $out['unknown']++;
                } elseif (! self::oldEnough($path)) {
                    $out['young']++;
                } else {
                    $known[$path] = $size;
                }
            }
        }
        $out['trash'] = array_values(array_filter(Storage::disk('local')->allFiles(self::TRASH), fn ($path) => self::stem($path) !== null));
        $out['used'] = self::named(array_map(self::stem(...), [...array_keys($known), ...$out['trash']]));
        $out['unused'] = array_filter($known, fn ($path) => ! isset($out['used'][self::stem($path)]), ARRAY_FILTER_USE_KEY);

        return $out;
    }

    /** Moves the file to the trash, after looking once more. False: it is in use, too young or could not be copied. */
    public static function remove(string $path): bool
    {
        $disk = Storage::disk('public');
        if (self::stem($path) === null || ! $disk->fileExists($path) || ! self::oldEnough($path) || BioUploads::isUsed($path)) {
            return false;
        }

        return self::move($disk, $path, Storage::disk('local'), self::TRASH.'/'.$path);
    }

    /** Puts back what is named again and deletes what waited long enough. @return array{restored: int, gone: int} */
    public static function tidyTrash(array $trash, array $used): array
    {
        $local = Storage::disk('local');
        $done = ['restored' => 0, 'gone' => 0];
        foreach ($trash as $path) {
            $original = substr($path, strlen(self::TRASH) + 1);
            if (isset($used[self::stem($path)])) {
                $done['restored'] += (int) (Storage::disk('public')->fileExists($original) || self::move($local, $path, Storage::disk('public'), $original));
            } elseif ($local->lastModified($path) < now()->subDays(self::TRASH_DAYS)->getTimestamp()) {
                $done['gone'] += (int) $local->delete($path);
            }
        }

        return $done;
    }

    /**
     * Brings bio_uploads in line with the disk: files from before the table get the account whose page names them, a page
     * that moved to another account takes its files along, and what no longer exists goes.
     */
    public static function reconcile(array $unused): void
    {
        $disk = Storage::disk('public');
        $owners = [];
        BioPage::query()->with('user:id')->chunkById(50, function ($pages) use (&$owners) {
            foreach ($pages as $page) {
                foreach (array_filter(BioUploads::ofPage($page), BioUploads::isPath(...)) as $path) {
                    $owners[$path][$page->user_id] = true;
                }
            }
        });
        DB::table('bio_uploads')->orderBy('id')->chunkById(500, function ($rows) use (&$owners, $disk, $unused) {
            foreach ($rows as $row) {
                $of = $owners[$row->path] ?? [];
                unset($owners[$row->path]);
                if (! $disk->fileExists($row->path)) {
                    DB::table('bio_uploads')->where('id', $row->id)->delete();

                    continue;
                }
                $change = [
                    'user_id' => $of === [] || isset($of[$row->user_id]) ? $row->user_id : array_key_first($of),
                    'unused_since' => isset($unused[$row->path]) ? ($row->unused_since ?? now()->toDateTimeString()) : null,
                ];
                if ($change !== ['user_id' => $row->user_id, 'unused_since' => $row->unused_since]) {
                    DB::table('bio_uploads')->where('id', $row->id)->update($change);
                }
            }
        });
        foreach ($owners as $path => $of) {
            if ($disk->fileExists($path)) {
                DB::table('bio_uploads')->insertOrIgnore(['user_id' => array_key_first($of), 'path' => $path, 'bytes' => (int) $disk->size($path), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    private static function stem(string $path): ?string
    {
        return preg_match(self::NAME, basename($path), $m) ? $m[1] : null;
    }

    private static function oldEnough(string $path): bool
    {
        $time = Storage::disk('public')->lastModified($path);

        return $time > 0 && $time < Carbon::now()->subHours(self::MIN_AGE_HOURS)->getTimestamp();
    }

    private static function move($from, string $path, $to, string $target): bool
    {
        $stream = $from->readStream($path);
        if (! $stream) {
            return false;
        }
        $written = $to->writeStream($target, $stream);
        is_resource($stream) && fclose($stream);

        return $written && $to->size($target) === $from->size($path) && $from->delete($path);
    }

    /**
     * Which of these file names appear anywhere.
     *
     * @param  list<string>  $stems
     * @return array<string, true>
     */
    private static function named(array $stems): array
    {
        $wanted = array_fill_keys($stems, true);
        $lengths = array_unique(array_map(strlen(...), $stems));
        $found = [];
        $look = function (?string $text) use ($wanted, $lengths, &$found) {
            if ($text === null || strlen($text) < 13) {
                return;
            }
            if (preg_match_all('/[A-Za-z0-9]{13,}+/', $text, $runs) === false) {
                throw new \RuntimeException('A text could not be read: '.preg_last_error_msg());
            }
            foreach ($runs[0] as $run) {
                // A name can be glued to what is before it (%2Fabc…), so every position counts.
                foreach ($lengths as $length) {
                    for ($i = 0, $last = strlen($run) - $length; $i <= $last; $i++) {
                        $part = substr($run, $i, $length);
                        if (isset($wanted[$part])) {
                            $found[$part] = true;
                        }
                    }
                }
            }
        };
        $look(json_encode([config('hop'), config('bio'), config('hop-ui')], JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES) ?: null);
        $tables = Schema::getTableListing(Schema::getCurrentSchemaName(), false);
        if ($missing = array_diff(['bio_pages', 'bio_links', 'bio_revisions', 'users'], $tables)) {
            throw new \RuntimeException('Tables not found: '.implode(', ', $missing));
        }
        foreach ($tables as $table) {
            if (preg_match(self::SKIP_TABLES, $table)) {
                continue;
            }
            $columns = array_column(array_filter(Schema::getColumns($table), fn ($c) => preg_match('/char|text|json|blob|binary|clob/i', $c['type_name'].' '.$c['type'])), 'name');
            if ($columns === []) {
                continue;
            }
            $key = collect(Schema::getIndexes($table))->firstWhere('primary', true)['columns'] ?? [];
            $query = DB::table($table);
            // By key where there is one: rows that come or go meanwhile do not shift the pages. bio_revisions rows are big.
            $rows = count($key) === 1 ? $query->select(array_unique([...$key, ...$columns]))->lazyById(100, $key[0]) : $query->select($columns)->cursor();
            foreach ($rows as $row) {
                foreach ($columns as $column) {
                    $look(is_resource($row->$column) ? stream_get_contents($row->$column) : ($row->$column === null ? null : (string) $row->$column));
                }
            }
        }

        return $found;
    }
}
