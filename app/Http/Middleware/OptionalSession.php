<?php

namespace App\Http\Middleware;

use Closure;
use Hop\Bio\Models\BioPage;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Cache;

/**
 * Laravel's session middleware, except that a first-time reader of a public bio page does not get a session.
 * Starting one writes a row to the sessions table and sets two cookies for every visitor, and a page that has no form,
 * poll, password or age gate has nothing to remember. Such a visit gets a throw-away in-memory session and no cookies.
 * A visitor who already has a session cookie, and every other route, behaves exactly as before.
 */
class OptionalSession extends StartSession
{
    /** How long "this page needs no session" is remembered; saving a block or the page forgets it at once. */
    public const REMEMBER_SECONDS = 60;

    public function handle($request, Closure $next)
    {
        if (! $this->statelessVisit($request)) {
            return parent::handle($request, $next);
        }
        $session = new Store((string) config('session.cookie'), new ArraySessionHandler(1));
        $session->start();
        $request->setLaravelSession($session);
        // Tells the page controller that nothing about this visit is remembered, so the response may be cached at the edge.
        $request->attributes->set('bio.stateless', true);
        $response = $next($request);
        // the CSRF middleware adds its token cookie to every response; a reader with no forms does not need it
        $response->headers->removeCookie('XSRF-TOKEN', config('session.path', '/'), config('session.domain'));
        $response->headers->removeCookie((string) config('session.cookie'), config('session.path', '/'), config('session.domain'));

        return $response;
    }

    private function statelessVisit(Request $request): bool
    {
        $name = $request->route()?->getName();
        // The QR picture and the web app file are the same for everybody, whatever is on the page and whoever asks.
        if ($request->isMethod('GET') && in_array($name, ['bio.public.manifest', 'bio.public.qr'], true)) {
            return true;
        }
        if (! $request->isMethod('GET') || ! in_array($name, ['bio.public.show', 'bio.public.shop'], true)
            || $request->hasCookie((string) config('session.cookie')) || self::hasRememberCookie($request)) {
            return false;
        }
        $slug = strtolower((string) $request->route('slug'));

        return $slug !== '' && self::pageNeedsNoSession($slug);
    }

    /** A "remember me" cookie signs its owner back in without a session cookie, so that visit is not anonymous. */
    private static function hasRememberCookie(Request $request): bool
    {
        foreach (array_keys($request->cookies->all()) as $name) {
            if (str_starts_with((string) $name, 'remember_')) {
                return true;
            }
        }

        return false;
    }

    /** No password, no content warning, and no form or poll block (both need a CSRF token): a plain page. */
    public static function pageNeedsNoSession(string $slug): bool
    {
        return Cache::remember('bio-stateless:'.$slug, self::REMEMBER_SECONDS, function () use ($slug) {
            $page = BioPage::bySlug($slug)->first();
            if (! $page || $page->password_enabled || $page->requiresContentWarning()) {
                return false;
            }

            return ! $page->links()->whereIn('type', ['form', 'poll'])->exists();
        });
    }

    public static function forget(string $slug): void
    {
        Cache::forget('bio-stateless:'.strtolower($slug));
    }
}
