<?php

namespace Hop\Bio\Support;

use App\Support\BioLimits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Which account stored which file, and how much that is together (table bio_uploads). The limit is for new files only:
 * nobody loses a file because of it.
 */
final class UploadLedger
{
    /** Writes a file that was just stored to the account. Over the account's total it is deleted again and refused. */
    public static function add(int $userId, string $path, string $field): string
    {
        $disk = Storage::disk('public');
        $bytes = (int) $disk->size($path);
        $limit = self::limit();
        $used = self::used($userId);
        if ($limit > 0 && $used + $bytes > $limit) {
            $disk->delete($path);
            throw ValidationException::withMessages([$field => __('There is no room for this file: you use :used MB of :total MB. Delete pictures or blocks you no longer need. Files in saved versions of a page count too.', [
                'used' => self::mb($used), 'total' => self::mb($limit),
            ])]);
        }
        DB::table('bio_uploads')->updateOrInsert(['path' => $path], ['user_id' => $userId, 'bytes' => $bytes, 'unused_since' => null, 'created_at' => now(), 'updated_at' => now()]);

        return $path;
    }

    /** Bytes; 0 is no limit. */
    public static function limit(): int
    {
        return BioLimits::get('bio.upload_total_mb') * 1048576;
    }

    public static function used(int $userId): int
    {
        return (int) DB::table('bio_uploads')->where('user_id', $userId)->sum('bytes');
    }

    /** @return list<string> */
    public static function pathsOf(int $userId): array
    {
        return DB::table('bio_uploads')->where('user_id', $userId)->pluck('path')->all();
    }

    public static function forget(string $path): void
    {
        DB::table('bio_uploads')->where('path', $path)->delete();
    }

    /** A picture was made smaller and has a new name. */
    public static function replaced(string $old, string $new): void
    {
        DB::table('bio_uploads')->where('path', $old)->update(['path' => $new, 'bytes' => (int) Storage::disk('public')->size($new), 'updated_at' => now()]);
    }

    /**
     * For the My pages screen: null while there is plenty of room.
     *
     * @return array{used: string, total: string, full: bool, unused: int, unusedMb: string}|null
     */
    public static function notice(int $userId): ?array
    {
        $limit = self::limit();
        $used = self::used($userId);
        if ($limit === 0 || $used < $limit * 0.8) {
            return null;
        }
        $unused = DB::table('bio_uploads')->where('user_id', $userId)->whereNotNull('unused_since');

        return ['used' => self::mb($used), 'total' => self::mb($limit), 'full' => $used >= $limit, 'unused' => $unused->count(), 'unusedMb' => self::mb((int) $unused->sum('bytes'))];
    }

    public static function mb(int $bytes): string
    {
        return (string) round($bytes / 1048576, 1);
    }
}
