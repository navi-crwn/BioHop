<?php

namespace Hop\Bio\Support;

use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * An open editor names itself (X-Editor-Tab: a random word per tab). The server keeps for a day which tab wrote a page or a
 * block last. When the answer to a save is lost on the way, the tab asks again with the version it still knows, and the
 * version has moved on by its own doing: that is no conflict. Only a change by somebody else is.
 */
final class EditorTab
{
    private const TTL = 86400;

    public static function of(Request $request): string
    {
        $tab = $request->header('X-Editor-Tab');

        return is_string($tab) && preg_match('/^[A-Za-z0-9]{8,40}$/', $tab) ? $tab : '';
    }

    public static function wrote(Request $request, BioPage|BioLink $what): void
    {
        if (($tab = self::of($request)) !== '') {
            Cache::put(self::key($what), $tab.' '.self::version($what), self::TTL);
        }
    }

    /** True when the version a request was made from is still the current one, or only this same tab moved it on. */
    public static function isCurrent(Request $request, BioPage|BioLink $what, mixed $seen): bool
    {
        if (! is_string($seen) || $seen === '') {
            return true; // a client that sends no version is not held to one
        }
        $now = self::version($what);
        if ($now === ($what instanceof BioPage ? (string) strtotime($seen) : $seen)) {
            return true;
        }

        return ($tab = self::of($request)) !== '' && Cache::get(self::key($what)) === $tab.' '.$now;
    }

    /**
     * Makes a new block once, however often the browser asks: after a lost answer it sends the same key again and gets the
     * block it already has. $make answers the block.
     *
     * @param  \Closure(): BioLink  $make
     * @return array{BioLink, bool} the block, and whether it was there already
     */
    public static function once(BioPage $page, mixed $key, \Closure $make): array
    {
        if (! is_string($key) || ! preg_match('/^[A-Za-z0-9]{8,40}$/', $key)) {
            return [$make(), false];
        }
        $name = 'bio-new-block:'.$page->id.':'.$key;

        return Cache::lock($name.':lock', 30)->block(20, function () use ($page, $name, $make) {
            $known = ($id = Cache::get($name)) ? $page->links()->find($id) : null;
            if ($known) {
                return [$known, true];
            }
            $block = $make();
            Cache::put($name, $block->id, self::TTL);

            return [$block, false];
        });
    }

    /** The answer to a save that was made from an older version of the page. */
    public static function pageConflict(): JsonResponse
    {
        return response()->json([
            'message' => __('This page was changed in another tab or window. Reload the editor to get the latest version.'),
            'conflict' => true,
        ], 409);
    }

    private static function version(BioPage|BioLink $what): string
    {
        return $what instanceof BioPage ? (string) $what->updated_at?->getTimestamp() : $what->contentVersion();
    }

    private static function key(BioPage|BioLink $what): string
    {
        return 'bio-editor-tab:'.($what instanceof BioPage ? 'page' : 'block').':'.$what->getKey();
    }
}
