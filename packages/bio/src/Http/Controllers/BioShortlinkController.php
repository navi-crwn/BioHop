<?php

namespace Hop\Bio\Http\Controllers;

use App\Http\Controllers\Controller;
use Hop\Bio\Contracts\ShortlinkCreator;
use Hop\Bio\Contracts\UrlSafety;
use Hop\Bio\Exceptions\ShortlinkBusy;
use Hop\Bio\Exceptions\ShortlinkUnavailable;
use Hop\Bio\Support\NoteKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Shorten this URL" and "pick one of my links" in the bio editor, through the
 * ShortlinkCreator contract the host app binds.
 */
class BioShortlinkController extends Controller
{
    public function __construct(private readonly ShortlinkCreator $shortlinks, private readonly UrlSafety $safety) {}

    public function search(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([], 200);
        }

        $raw = $request->query('query');
        if ($raw !== null && ! is_string($raw)) {
            return response()->json(['message' => 'query must be text'], 422);
        }
        $query = trim(mb_substr((string) $raw, 0, 100));
        try {
            return response()->json($this->shortlinks->search($user, $query, 20))->header('Cache-Control', 'no-store');
        } catch (ShortlinkBusy $e) {
            return self::busy($e->retryAfter);
        } catch (ShortlinkUnavailable $e) {
            report($e);

            return response()->json(['message' => __('LinkHop is not reachable right now. You can still paste any URL.')], 503, ['Retry-After' => '60']);
        }
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2000'],
            'title' => ['nullable', 'string', 'max:255'],
        ]);
        NoteKeys::assertNone($data);
        $url = self::normalizeUrl($data['url']);
        if ($reason = $this->safety->rejectionReason($url, (string) ($data['title'] ?? ''))) {
            return response()->json(['message' => $reason, 'errors' => ['url' => [$reason]]], 422);
        }
        try {
            $link = $this->shortlinks->findOrCreate($user, $url, $data['title'] ?? null);
        } catch (ShortlinkBusy $e) {
            return self::busy($e->retryAfter);
        } catch (ShortlinkUnavailable $e) {
            report($e);

            // The block is saved with its original URL; the member can shorten it later.
            return response()->json(['message' => __('The shortener could not make a short link right now. Your original URL was kept.')], 503);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => __('The shortener could not make a short link right now. Your original URL was kept.')], 500);
        }

        return response()->json($link, $link['reused'] ? 200 : 201);
    }

    /**
     * 429 in the member's words: what is going on and when to try again. Also the answer of our own limit on these routes
     * (AppServiceProvider, "shorten"), so both read the same.
     */
    public static function busy(?int $seconds): JsonResponse
    {
        if ($seconds === null) {
            return response()->json(['message' => __('You have made as many short links as LinkHop allows for today. Try again tomorrow; the long address works in the meantime.')], 429);
        }
        // a little over the full number, so 60 seconds reads "1 minute" and not "59 seconds"
        $when = now()->addSeconds($seconds)->addMilliseconds(900)->locale(str_replace('-', '_', app()->getLocale()))->diffForHumans();

        return response()->json([
            'message' => __('Too many short link requests at once. Try again :when; the long address works in the meantime.', ['when' => $when]),
            'retry_after' => $seconds,
        ], 429, ['Retry-After' => (string) $seconds]);
    }

    /** Adds https:// when no scheme was typed. */
    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);

        return preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url) ? $url : 'https://'.ltrim($url, '/');
    }
}
