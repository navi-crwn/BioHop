<?php

namespace Hop\Bio\Support;

use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A page address that comes free (page deleted or renamed, account deleted) stays closed to other people for 90 days, so
 * nobody can take over the visitors, printed QR codes and shared links of somebody else. The same account may take it
 * back at once.
 *
 * Every address in use has a row too (released_at null). The hub deletes the pages of a deleted account itself, before it
 * tells BioHop, and by then the pages are no longer there to read the address from. After an account deletion only the
 * address and the date are left.
 */
final class SlugHold
{
    public const DAYS = 90;

    private const TABLE = 'bio_slug_holds';

    /** The address is in use by this account. */
    public static function claim(string $slug, ?int $userId): void
    {
        self::quietly(fn () => DB::table(self::TABLE)->updateOrInsert(['slug' => $slug], ['user_id' => $userId, 'released_at' => null]));
    }

    /** The account gave the address up (deleted the page, or renamed it). */
    public static function release(string $slug, ?int $userId): void
    {
        self::quietly(fn () => DB::table(self::TABLE)->updateOrInsert(['slug' => $slug], ['user_id' => $userId, 'released_at' => now()]));
    }

    /** No hold: a page an administrator or the abuse scan removed. */
    public static function forget(string $slug): void
    {
        self::quietly(fn () => DB::table(self::TABLE)->where('slug', $slug)->delete());
    }

    /** The account is gone: all its addresses are on hold, with nothing left that says whose they were. */
    public static function releaseAccount(int $userId): void
    {
        self::quietly(function () use ($userId) {
            DB::table(self::TABLE)->where('user_id', $userId)->whereNull('released_at')->update(['released_at' => now()]);
            DB::table(self::TABLE)->where('user_id', $userId)->update(['user_id' => null]);
        });
    }

    /** Until when the address is closed to this account; null when it is not on hold for them. */
    public static function until(string $slug, ?int $userId): ?CarbonInterface
    {
        $row = self::quietly(fn () => DB::table(self::TABLE)->where('slug', $slug)->first());
        if (! $row || ($row->user_id !== null && $userId !== null && (int) $row->user_id === $userId)) {
            return null;
        }
        // Not released, though the caller found no page: the hub has deleted the account and its event is still on its way.
        $until = ($row->released_at ? Carbon::parse($row->released_at) : now())->copy()->addDays(self::DAYS);

        return $until->isFuture() ? $until : null;
    }

    /** Validation rule for a new address; $current is the one the page already has. */
    public static function rule(?int $userId, ?string $current = null): \Closure
    {
        return function ($attribute, $value, $fail) use ($userId, $current) {
            if (! is_string($value) || $value === $current || DB::table('bio_pages')->where('slug', $value)->exists()) {
                return; // in use: "already taken" says enough
            }
            if ($until = self::until($value, $userId)) {
                $fail(__('This address belonged to somebody else’s page and is on hold until :date. Choose another one.', ['date' => $until->locale(str_replace('-', '_', app()->getLocale()))->isoFormat('LL')]));
            }
        };
    }

    /** Daily: holds that ended go, and an address without a page whose release was missed starts its 90 days. */
    public static function prune(): int
    {
        return (int) self::quietly(function () {
            DB::table(self::TABLE)->whereNull('released_at')
                ->whereNotExists(fn ($q) => $q->from('bio_pages')->whereColumn('bio_pages.slug', self::TABLE.'.slug'))
                ->update(['released_at' => now()]);
            DB::table(self::TABLE)->whereNotNull('user_id')
                ->whereNotExists(fn ($q) => $q->from('users')->whereColumn('users.id', self::TABLE.'.user_id'))
                ->update(['user_id' => null]);

            return DB::table(self::TABLE)->where('released_at', '<', now()->subDays(self::DAYS))->delete();
        });
    }

    /** Between a deploy's new code and its migration the table is not there yet: pages go on working, without holds. */
    private static function quietly(callable $do): mixed
    {
        try {
            return $do();
        } catch (QueryException $e) {
            report($e);

            return null;
        }
    }
}
