<?php

namespace App\Support;

use App\Models\AbuseFlag;
use App\Models\BioFlagScope;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Models\BioRevision;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * What a moderator (or abuse:scan) decided about a page or block, and what that means for its owner. The decision is a
 * row in the shared abuse_flags table:
 *
 *   disabled  switched off by abuse:scan, or a page unpublished by an admin. Deleted by the purge after 30 days, as always.
 *   held      a block an admin switched off. No purge takes it.
 *   marked    a page an admin marked as adult or sensitive.
 *
 * While the row stands (it is not dismissed) the owner cannot undo it. The models ask here whenever they are saved, so an
 * editor, a version, an import or a copy cannot go around it.
 */
final class Moderation
{
    private const LEVELS = ['none' => 0, 'sensitive' => 1, 'adult' => 2];

    private static bool $acting = false;

    /** Runs a change made by a moderator: the guards on the models step aside. */
    public static function acting(callable $change): mixed
    {
        $before = self::$acting;
        self::$acting = true;
        try {
            return $change();
        } finally {
            self::$acting = $before;
        }
    }

    public static function isActing(): bool
    {
        return self::$acting;
    }

    // ---- decisions ----

    /** An admin switches a block off. */
    public static function hold(BioLink $block): void
    {
        $wasOn = (bool) $block->is_active;
        self::acting(fn () => $block->forceFill(['is_active' => false])->save());
        if (! self::hasFlags() || AbuseFlag::locks('bio_link', $block->id)) {
            return;
        }
        $flag = AbuseFlag::create([
            'subject_type' => 'bio_link', 'subject_id' => $block->id, 'user_id' => $block->bioPage?->user_id, 'score' => 100, 'signals' => [],
            'action' => AbuseFlag::ACTION_HELD, 'status' => AbuseFlag::STATUS_CONFIRMED, 'summary' => 'Disabled by an admin',
        ]);
        self::note($flag, self::contents($block), $wasOn ? 'on' : 'off');
    }

    /** An admin unpublishes a page. */
    public static function unpublish(BioPage $page, string $summary): void
    {
        $wasOn = (bool) $page->is_published;
        self::acting(fn () => $page->forceFill(['is_published' => false])->save());
        if (! self::hasFlags()) {
            return;
        }
        $flag = AbuseFlag::firstOrCreate(
            ['subject_type' => 'bio_page', 'subject_id' => $page->id, 'action' => AbuseFlag::ACTION_DISABLED, 'status' => AbuseFlag::STATUS_CONFIRMED],
            ['user_id' => $page->user_id, 'score' => 100, 'signals' => [], 'summary' => $summary]
        );
        if ($flag->wasRecentlyCreated) {
            self::note($flag, $page->destinations(), $wasOn ? 'on' : 'off');
        }
    }

    /**
     * An admin lifts what was decided: the item goes back on, unless its owner had it off before the moderator did.
     * Every finding on it counts as dismissed, for the addresses it holds now.
     */
    public static function lift(BioPage|BioLink $item): void
    {
        $on = true;
        if (self::hasFlags()) {
            $type = self::type($item);
            $on = BioFlagScope::find(self::standingLock($type, $item->id)?->id)?->before !== 'off';
            foreach (AbuseFlag::where('subject_type', $type)->where('subject_id', $item->id)->where('action', '!=', AbuseFlag::ACTION_MARKED)->get() as $flag) {
                $flag->update(['status' => AbuseFlag::STATUS_DISMISSED]);
                self::note($flag, $item instanceof BioLink ? self::contents($item) : $item->destinations());
            }
        }
        if ($on) {
            self::acting(fn () => $item->forceFill([$item instanceof BioPage ? 'is_published' : 'is_active' => true])->save());
        }
    }

    /** An admin marks a page as adult or sensitive. A new mark replaces the one before. */
    public static function mark(BioPage $page, string $level): void
    {
        $before = $page->content_warning;
        self::acting(fn () => $page->forceFill(['is_adult_content' => $level === 'adult', 'content_warning' => $level])->save());
        if (! self::hasFlags()) {
            return;
        }
        if ($old = self::standingMark($page->id)) {
            $before = BioFlagScope::find($old->id)?->before ?? $before;
            $old->update(['status' => AbuseFlag::STATUS_DISMISSED]);
        }
        $flag = AbuseFlag::create([
            'subject_type' => 'bio_page', 'subject_id' => $page->id, 'user_id' => $page->user_id, 'score' => 0, 'signals' => [$level],
            'action' => AbuseFlag::ACTION_MARKED, 'status' => AbuseFlag::STATUS_CONFIRMED, 'summary' => 'Marked as '.$level.' by an admin',
        ]);
        self::note($flag, [], $before);
    }

    /** An admin takes the mark off: the page gets $to, or what its owner had chosen before the mark. */
    public static function unmark(BioPage $page, ?string $to = null): void
    {
        $mark = self::hasFlags() ? self::standingMark($page->id) : null;
        $to ??= BioFlagScope::find($mark?->id)?->before ?? 'none';
        $mark?->update(['status' => AbuseFlag::STATUS_DISMISSED]);
        self::acting(fn () => $page->forceFill(['is_adult_content' => $to === 'adult', 'content_warning' => $to])->save());
    }

    // ---- what stands ----

    public static function standingLock(string $type, int $id): ?AbuseFlag
    {
        return self::standing($type, $id)->whereIn('action', AbuseFlag::LOCKING)->latest('id')->first();
    }

    public static function standingMark(int $pageId): ?AbuseFlag
    {
        return self::standing('bio_page', $pageId)->where('action', AbuseFlag::ACTION_MARKED)->latest('id')->first();
    }

    /** The least a page's content warning may be: "none" when no moderator marked it. */
    public static function markLevel(?int $pageId): string
    {
        $level = $pageId ? (self::standingMark($pageId)?->signals[0] ?? 'none') : 'none';

        return isset(self::LEVELS[$level]) ? $level : 'none';
    }

    public static function isLower(string $warning, string $mark): bool
    {
        return (self::LEVELS[$warning] ?? 0) < self::LEVELS[$mark];
    }

    /** Why this block may not be shown, or null: a decision stands on it, or on a block of the same account with one of its addresses or the same text. */
    public static function refusal(BioLink $block, ?int $ownerId = null): ?string
    {
        if ($block->exists && $flag = self::standingLock('bio_link', $block->id)) {
            return self::reason($flag);
        }

        return self::holdsAddress($ownerId ?? $block->bioPage?->user_id, self::contents($block))
            ? __('A moderator switched off a block with this address or text, so it cannot be used again.').' '.self::support() : null;
    }

    /** Whether a standing decision on a block of this account covers one of the addresses. */
    public static function holdsAddress(?int $ownerId, array $destinations): bool
    {
        if (! $ownerId || $destinations === []) {
            return false;
        }
        $held = AbuseFlag::where('user_id', $ownerId)->where('subject_type', 'bio_link')->whereIn('action', AbuseFlag::LOCKING)
            ->where('status', '!=', AbuseFlag::STATUS_DISMISSED)->pluck('id');

        return $held->isNotEmpty() && BioFlagScope::whereIn('flag_id', $held)->get()
            ->contains(fn (BioFlagScope $scope) => array_intersect($scope->destinations, self::hashes($destinations)) !== []);
    }

    /** What a decision on a block is about: its addresses, or its text when it has none. @return array<array-key, string> */
    private static function contents(BioLink $block): array
    {
        if ($addresses = $block->destinations()) {
            return $addresses;
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags(implode(' ', [$block->content, $block->html_content, $block->description]))));

        return $text === '' ? [] : ['text:'.mb_strtolower($text)];
    }

    /** What the owner reads. An admin's own note stays in the activity log. */
    public static function reason(AbuseFlag $flag): string
    {
        $signals = $flag->signals ?? [];
        $has = fn (string ...$any) => array_intersect($any, $signals) !== [];

        return match (true) {
            $signals === [] => __('A moderator switched this off because it goes against the rules.'),
            $has('blacklisted') => __('This was switched off because an address in it is on our block list.'),
            $has('phishing', 'phishing_shape', 'brand_spoof') => __('This was switched off because it looks like a page that steals passwords or codes.'),
            $has('malware', 'executable_download', 'tunnel_host', 'dangerous_scheme') => __('This was switched off because an address in it can harm visitors.'),
            $has('gambling', 'scam') => __('This was switched off because it looks like gambling or a scam.'),
            default => __('This was switched off by our safety check.'),
        }.' '.self::support();
    }

    /**
     * What stands on a page and its blocks, for the editor and the page list.
     *
     * @return array{page: ?string, mark: string, blocks: array<int, string>}
     */
    public static function forOwner(BioPage $page): array
    {
        $lock = self::standingLock('bio_page', $page->id);
        $blocks = AbuseFlag::where('subject_type', 'bio_link')->whereIn('subject_id', $page->links->pluck('id'))
            ->whereIn('action', AbuseFlag::LOCKING)->where('status', '!=', AbuseFlag::STATUS_DISMISSED)->orderBy('id')->get();

        return [
            'page' => $lock ? self::reason($lock) : null,
            'mark' => self::markLevel($page->id),
            'blocks' => $blocks->mapWithKeys(fn (AbuseFlag $f) => [(int) $f->subject_id => self::reason($f)])->all(),
        ];
    }

    // ---- copies and versions ----

    /** A copy of a block, or one brought back from a version, is under the same decision as the one it came from. */
    public static function inherit(string $type, int $fromId, BioPage|BioLink $copy): void
    {
        $lock = $type === 'bio_link' ? self::standingLock($type, $fromId) : null;
        $mark = $type === 'bio_page' ? self::standingMark($fromId) : null;
        foreach (array_filter([$lock, $mark]) as $flag) {
            // `held`, also when the original waits for the purge: that decision was about the original
            $new = $flag->replicate()->fill([
                'subject_id' => $copy->id, 'action' => $flag === $mark ? AbuseFlag::ACTION_MARKED : AbuseFlag::ACTION_HELD, 'status' => AbuseFlag::STATUS_CONFIRMED,
            ]);
            $new->save();
            $scope = BioFlagScope::find($flag->id);
            BioFlagScope::updateOrCreate(['flag_id' => $new->id], ['destinations' => $scope?->destinations ?? [], 'before' => $scope?->before]);
        }
        if ($lock && $copy instanceof BioLink && $copy->is_active) {
            $copy->update(['is_active' => false]);
        }
    }

    /** Takes a block a moderator deleted out of the page's versions, so that restoring one does not bring it back. */
    public static function dropFromVersions(BioLink $block): void
    {
        $gone = self::hashes($block->destinations());
        BioRevision::where('bio_page_id', $block->bio_page_id)->select('id')->each(function (BioRevision $row) use ($block, $gone) {
            $revision = BioRevision::find($row->id);
            $data = json_decode((string) $revision?->snapshot, true);
            if (! is_array($data['blocks'] ?? null)) {
                return;
            }
            // by id, and by address: the same block restored from a version before has a new id
            $keep = array_values(array_filter($data['blocks'], fn ($b) => ($b['id'] ?? null) !== $block->id
                && (($b['type'] ?? null) !== $block->type || array_intersect($gone, self::hashes(BioLink::destinationsOf((array) $b))) === [])));
            if (count($keep) < count($data['blocks'])) {
                $revision->forceFill(['blocks_count' => count($keep), 'snapshot' => json_encode(['blocks' => $keep] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)])->save();
            }
        });
    }

    // ---- scopes ----

    /** Adds addresses to what a finding covers; $before is written once. */
    public static function note(AbuseFlag $flag, array $destinations, ?string $before = null): void
    {
        $scope = BioFlagScope::firstOrNew(['flag_id' => $flag->id]);
        $scope->destinations = array_values(array_unique([...($scope->destinations ?? []), ...self::hashes($destinations)]));
        $scope->before ??= $before;
        $scope->save();
    }

    /** @return list<string> a keyed hash per address: a finding never holds the address itself */
    public static function hashes(array $destinations): array
    {
        return array_values(array_unique(array_map(function (string $url) {
            $url = explode('#', trim($url), 2)[0];
            $url = preg_replace_callback('#^[a-z][a-z0-9+.-]*:(//[^/?]*)?#i', fn ($m) => strtolower($m[0]), $url);

            return substr(hash_hmac('sha256', rtrim($url, '/'), (string) config('app.key')), 0, 32);
        }, array_values($destinations))));
    }

    private static function standing(string $type, int $id): Builder
    {
        return AbuseFlag::where('subject_type', $type)->where('subject_id', $id)->where('status', '!=', AbuseFlag::STATUS_DISMISSED);
    }

    private static function type(Model $item): string
    {
        return $item instanceof BioPage ? 'bio_page' : 'bio_link';
    }

    private static function support(): string
    {
        return __('Contact support if you think this is a mistake.');
    }

    /** The shared table belongs to the hub; the admin API answers without it. */
    private static function hasFlags(): bool
    {
        return Schema::hasTable('abuse_flags');
    }
}
