<?php

namespace Hop\Bio\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Models\AbuseFlag;
use App\Services\TurnstileService;
use App\Support\ClientNetwork;
use App\Support\QrPng;
use App\Support\VisitorHash;
use Hop\Bio\Contracts\UrlSafety;
use Hop\Bio\Contracts\UserAgentParser;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Models\BioPollVote;
use Hop\Bio\Support\ImageMeta;
use Hop\Bio\Support\VisitorCountry;
use Hop\Bio\Support\Webhooks;
use Hop\Safety\SafeContent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

use function Illuminate\Support\defer;

class PublicBioController extends Controller
{
    private const VISITOR_COOKIE = 'hel_vid';

    private const COUNTED_CLICKS_PER_IP = 20;

    /** Counted views per address per page per day; like clicks, clearing cookies cannot inflate the number past this. */
    private const COUNTED_VIEWS_PER_IP = 20;

    /** How long an edge (Cloudflare) may serve a public page, and for how long after that a stale copy while it refreshes. */
    public const EDGE_TTL = 60;

    public const EDGE_STALE = 300;

    /** hel.ink/b/shop/{slug}: the same page with the Shop open; a page that sells nothing goes to its links. */
    public function shop(Request $request, string $slug)
    {
        $page = BioPage::bySlug($slug)->first();
        if (! $page || ! $page->links()->active()->where('type', 'product')->exists()) {
            return $this->toPage($request, $slug, 302);
        }
        $request->attributes->set('openShop', true);

        return $this->show($request, $slug);
    }

    public function show(Request $request, string $slug)
    {
        // One address per page: lower case, no trailing slash (the canonical link names it). Only for reading (GET, HEAD); the
        // password and age gates post to the address they were shown on. Relative, so the visitor stays on the host they used.
        if (in_array($request->getMethod(), ['GET', 'HEAD'], true) && ($slug !== strtolower($slug) || str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/'))) {
            $query = $request->getQueryString();

            return new RedirectResponse('/b/'.strtolower($slug).($query !== null ? '?'.$query : ''), 301);
        }
        $bioPage = BioPage::with(['links' => function ($query) {
            $query->active()->whereNotIn('type', BioLink::RETIRED_TYPES)->ordered();
        }])
            ->bySlug($slug)
            ->first();
        // Page not found or not published
        if (! $bioPage) {
            return response()->view('bio::not-found', ['slug' => $slug], 404);
        }
        if (! $this->isVisible($bioPage)) {
            // The owner can send visitors of an unpublished page somewhere else (a real address, checked on save). A page a
            // moderator took down sends nobody anywhere.
            if ($bioPage->fallback_url && $bioPage->is_published === false && ! $bioPage->user?->isSuspended() && ! $request->attributes->get('hop.embed')
                && ! AbuseFlag::locks('bio_page', $bioPage->id)) {
                return redirect()->away(SafeContent::url($bioPage->fallback_url))->header('Referrer-Policy', 'strict-origin-when-cross-origin');
            }

            return response()->view('bio::not-found', ['slug' => $slug, 'unpublished' => true], 404);
        }
        // Password protection check
        if ($this->needsPassword($bioPage)) {
            $sessionKey = "bio_unlocked_{$bioPage->id}";
            if ($request->isMethod('post') && $request->has('password')) {
                $key = 'bio-password:'.$bioPage->id.':'.ClientNetwork::hash($request->ip());
                if (RateLimiter::tooManyAttempts($key, 10)) {
                    return view('bio::password', compact('bioPage'))->withErrors(['password' => __('Too many attempts. Try again later.')]);
                }
                RateLimiter::hit($key, 600);
                if ($this->passwordMatches($request->input('password'), $bioPage->password)) {
                    RateLimiter::clear($key);
                    session([$sessionKey => true]);

                    // 303 turns the POST into a GET (no resubmit warning), back to the address the visitor came by
                    return $this->backToGatedPage($request);
                } else {
                    return view('bio::password', compact('bioPage'))->withErrors(['password' => __('That password is not right.')]);
                }
            } else {
                return view('bio::password', compact('bioPage'));
            }
        }
        // Content warning & 18+ Age verification check
        if ($this->needsAgeCheck($bioPage, $request)) {
            $sessionKey = "bio_age_verified_{$bioPage->id}";
            if ($request->isMethod('post') && in_array($request->input('age_confirm'), ['yes', '1', 'continue'], true)) {
                session([$sessionKey => true]);

                $response = $this->backToGatedPage($request);
                if ($request->boolean('remember')) {
                    $response->withCookie(new Cookie("hop_gate_bio_{$bioPage->id}", '1', now()->addDay(), '/', null, $request->isSecure(), true, false, 'lax'));
                }

                return $response;
            } else {
                return view('bio::age-verify', compact('bioPage'));
            }
        }
        // A button without an address and an empty block are not drawn, and they do not count as a block or keep a collection open.
        $bioPage->setRelation('links', $bioPage->links->reject(fn (BioLink $link) => $link->isDeadButton() || $link->isEmptyBlock())->values());
        $embed = (bool) $request->attributes->get('hop.embed');
        // An anonymous visit to a plain page may be served from the edge for a minute. The visit is then counted by a
        // beacon from the page (view()), because the server does not see the visitors a cache answers.
        if ($this->edgeCacheable($request, $bioPage)) {
            $response = response()->view('bio::show', ['bioPage' => $bioPage, 'viewBeacon' => ! $embed]);
            $response->setCache(['public' => true, 'max_age' => 0, 's_maxage' => self::EDGE_TTL, 'stale_while_revalidate' => self::EDGE_STALE]);
            $response->headers->set('Vary', 'Cookie');

            return $response;
        }
        // A copy of the page inside another page (the BioHop home) is not a visit.
        if (! $embed) {
            $this->countView($bioPage, $request);
        }

        return view('bio::show', compact('bioPage'));
    }

    /**
     * After a gate was passed: the same path and query on the same host. The session cookie belongs to the host the
     * visitor came by (hel.ink/b/...), and url() would name the app host (bio.hel.ink, forceRootUrl), whose session
     * has no confirmation: the gate showed again and the visitor ended up on the other address (A-8).
     */
    private function backToGatedPage(Request $request): RedirectResponse
    {
        $query = $request->getQueryString();

        return new RedirectResponse('/'.ltrim($request->path(), '/').($query !== null ? '?'.$query : ''), 303);
    }

    /**
     * To a public page on the host the visitor came by, for the same reason: a message kept in the session of hel.ink
     * is not there on bio.hel.ink.
     */
    private function toPage(Request $request, string $slugAndAnchor, int $status = 303): RedirectResponse
    {
        $response = new RedirectResponse('/b/'.$slugAndAnchor, $status);
        $response->setRequest($request);
        if ($request->hasSession()) {
            $response->setSession($request->session());
        }

        return $response;
    }

    /**
     * POST /b/{slug}/view: a visit to a page that came from the edge cache. Counted once per visitor like a click
     * (de-duplication cookie, else address and browser, at most 20 per address a day). Answers 204 and sets no cookie.
     */
    public function view(Request $request, string $slug)
    {
        $bioPage = BioPage::bySlug($slug)->first();
        abort_unless($this->isVisible($bioPage), 404);
        // A gated page is never cached, so its visits are counted when the page itself is served; a beacon for it is noise.
        if (! $bioPage->password_enabled && ! $bioPage->requiresContentWarning()) {
            $this->countView($bioPage, $request);
        }

        return response()->noContent()->header('Cache-Control', 'no-store, private');
    }

    /**
     * Whether this response is the same for every anonymous visitor, so an edge may keep it: nothing remembered about
     * the visit (OptionalSession), nobody signed in, the default language, and a page without a password, content
     * warning, form or poll (those render a visitor's own token, errors or vote).
     */
    protected function edgeCacheable(Request $request, BioPage $bioPage): bool
    {
        return $request->isMethod('GET')
            && (bool) $request->attributes->get('bio.stateless')
            && $request->user() === null
            && ! $request->query->has('lang') && ! $request->hasCookie(SetLocale::COOKIE)
            && ! $bioPage->password_enabled && ! $bioPage->requiresContentWarning()
            && $bioPage->links->whereIn('type', ['form', 'poll'])->isEmpty();
    }

    public function click(BioLink $bioLink)
    {
        // Disabled blocks / hidden pages must not keep redirecting.
        $bioPage = $bioLink->bioPage;
        $ua = app(UserAgentParser::class)->parse(request()->userAgent());
        // An app block goes to the store for the visitor's system; other blocks go to their address. Retired types never redirect.
        $target = match ($bioLink->type) {
            'whatsapp' => '#',
            'app' => $bioLink->appTarget((string) ($ua['os'] ?? '')) ?? '#',
            default => SafeContent::url($bioLink->url, UrlSafety::BIO_SCHEMES),
        };
        if (! $bioLink->is_active || $bioLink->archived_at || ! $bioLink->isLive() || ! $this->isVisible($bioPage) || $target === '#') {
            abort(404);
        }
        // Rules on a link (country, device, system, hours) can send this visitor somewhere else; the first match wins.
        if ($bioLink->type === 'link' && $bioLink->routingRules() !== []) {
            $routed = $bioLink->routedUrl($ua, fn () => VisitorCountry::of(request()), now($bioLink->rulesTimezone($bioPage->user)));
            if ($routed && SafeContent::url($routed, UrlSafety::BIO_SCHEMES) !== '#') {
                $target = SafeContent::url($routed, UrlSafety::BIO_SCHEMES);
            }
        }
        if ($bioPage->auto_utm) {
            $target = self::withUtm($target, $bioPage->slug);
        }
        // Same gates as show(): never reveal a destination behind a password or age check.
        if ($this->needsPassword($bioPage) || $this->needsAgeCheck($bioPage)) {
            return $this->toPage(request(), $bioPage->slug, 302);
        }
        // A link with its own PIN asks for it once per session.
        if ($this->needsPin($bioLink)) {
            return response()->view('bio::link-pin', compact('bioLink'));
        }
        $ipAddress = request()->ip();
        $visitorId = $this->visitorId();
        $newVisitorId = $visitorId === null && ! $ua['bot'] ? Str::random(32) : null;
        // Visitors always reach the destination; limits only decide whether the click is counted.
        // Dedup by visitor cookie (people sharing one IP still count separately), falling back to IP + User-Agent.
        // At most 20 counted clicks per IP per block per 10 minutes, so clearing cookies cannot inflate counts.
        $dedupKey = 'bio_click:'.$bioLink->id.':'.($visitorId ?? sha1(VisitorHash::make($ipAddress).'|'.request()->userAgent()));
        $ipKey = "bio_click_ip:{$bioLink->id}:".VisitorHash::make($ipAddress);
        // HEAD only asks where the link goes (chat apps, monitors): nobody clicked.
        if (! $ua['bot'] && ! $bioPage->privacy_mode && ! request()->isMethod('HEAD')
            && ! RateLimiter::tooManyAttempts($ipKey, self::COUNTED_CLICKS_PER_IP)
            && Cache::add($dedupKey, true, now()->addMinutes(10))) {
            RateLimiter::hit($ipKey, 600);
            $click = [
                'ip_address' => $ipAddress,
                'device' => strtolower($ua['device']),
                'browser' => $ua['browser'],
                'referrer' => request()->header('referer'),
                'source' => in_array(request()->query('s'), self::SOURCES, true) ? request()->query('s') : null,
            ];
            // A country lookup can take seconds for a new IP; record after the redirect is sent.
            $visit = request();
            defer(fn () => $bioLink->recordClick($click + ['country' => VisitorCountry::of($visit)]));
        }
        // A click redirect is for visitors, never for search engines (robots.txt also closes /b/click/).
        $response = redirect()->away($target)->header('Referrer-Policy', 'strict-origin-when-cross-origin')->header('X-Robots-Tag', 'noindex, nofollow');
        if ($newVisitorId !== null) {
            // The click just made under IP + User-Agent also covers the new cookie, so it is not counted twice.
            Cache::put("bio_click:{$bioLink->id}:{$newVisitorId}", true, now()->addMinutes(10));
            $response->withCookie(cookie(self::VISITOR_COOKIE, $newVisitorId, 60 * 24 * 365, null, null, null, true, false, 'lax'));
        }

        return $response;
    }

    /**
     * Anonymous random id used only to de-duplicate clicks; null when the visitor has none yet.
     */
    protected function visitorId(): ?string
    {
        $id = request()->cookie(self::VISITOR_COOKIE);

        return is_string($id) && preg_match('/^[A-Za-z0-9]{32}$/', $id) ? $id : null;
    }

    public function qr(string $slug)
    {
        $bioPage = BioPage::bySlug($slug)->first();
        abort_unless($this->isVisible($bioPage), 404);
        $url = public_url('b/'.$bioPage->slug).'?src=qr';
        $qrCode = QrPng::render($url, 512, margin: 2);

        return response($qrCode)
            ->header('Content-Type', 'image/png')
            ->header('Content-Disposition', "attachment; filename=\"{$bioPage->slug}-qr.png\"");
    }

    /** The page as an installable web app: a name, an icon, and a start address that counts those visits as "pwa". */
    public function manifest(string $slug)
    {
        $bioPage = BioPage::bySlug($slug)->first();
        abort_unless($this->isVisible($bioPage), 404);
        $pick = function (?string $value) {
            return $value && preg_match('/#[0-9a-fA-F]{6}\b/', $value, $m) ? $m[0] : null;
        };
        $themes = config('bio-themes.presets');
        $theme = $themes[$bioPage->theme] ?? null;
        $color = $pick($bioPage->background_value) ?: $pick($bioPage->background_color) ?: $pick($bioPage->background_gradient) ?: $pick($theme['background'] ?? null) ?: '#ffffff';
        $icons = [];
        if ($bioPage->avatar_url && ($meta = ImageMeta::for($bioPage->avatar_url))) {
            $ext = strtolower(pathinfo($bioPage->avatar_url, PATHINFO_EXTENSION));
            $icons[] = ['src' => bio_media_url($bioPage->avatar_url), 'sizes' => $meta['w'].'x'.$meta['h'], 'type' => ['webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif'][$ext] ?? 'image/png', 'purpose' => 'any'];
        }

        return response()->json([
            'name' => $bioPage->title,
            'short_name' => Str::limit($bioPage->title, 12, ''),
            'start_url' => '/b/'.$bioPage->slug.'?src=pwa',
            'scope' => '/b/'.$bioPage->slug,
            'display' => 'standalone',
            'background_color' => $color,
            'theme_color' => $color,
            'icons' => $icons,
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=300']);
    }

    /** Adds utm_source/medium/campaign to an http(s) address that has no UTM parameters of its own. */
    public static function withUtm(string $url, string $slug): string
    {
        if (! preg_match('#^https?://#i', $url) || preg_match('/[?&]utm_[a-z]+=/i', $url)) {
            return $url;
        }
        $query = http_build_query(['utm_source' => 'biohop', 'utm_medium' => 'bio', 'utm_campaign' => $slug]);
        [$base, $fragment] = array_pad(explode('#', $url, 2), 2, null);

        return $base.(str_contains($base, '?') ? '&' : '?').$query.($fragment !== null ? '#'.$fragment : '');
    }

    protected function isVisible(?BioPage $bioPage): bool
    {
        return $bioPage && $bioPage->is_published && ! $bioPage->user?->isSuspended();
    }

    protected function needsPassword(BioPage $bioPage): bool
    {
        return $bioPage->password_enabled && $bioPage->password && ! session("bio_unlocked_{$bioPage->id}");
    }

    protected function needsAgeCheck(BioPage $bioPage, ?Request $request = null): bool
    {
        if (! $bioPage->requiresContentWarning()) {
            return false;
        }

        $sessionKey = "bio_age_verified_{$bioPage->id}";
        if (session($sessionKey)) {
            return false;
        }

        $req = $request ?? request();
        if ($req && $req->cookie("hop_gate_bio_{$bioPage->id}")) {
            return false;
        }

        return true;
    }

    /** POST /b/poll/{public_id}: one vote per device (keyed hash of address and browser); a second try just shows the results. */
    public function vote(Request $request, BioLink $bioLink)
    {
        $bioPage = $bioLink->bioPage;
        if ($bioLink->type !== 'poll' || ! $bioLink->is_active || $bioLink->archived_at || ! $bioLink->isLive() || ! $this->isVisible($bioPage) || $bioLink->pollOptions() === []) {
            abort(404);
        }
        if ($this->needsPassword($bioPage) || $this->needsAgeCheck($bioPage)) {
            return $this->toPage(request(), $bioPage->slug, 302);
        }
        $back = $this->toPage($request, $bioPage->slug.'#poll-'.$bioLink->public_id);
        $count = count($bioLink->pollOptions());
        $choice = $request->input('option');
        if (! is_numeric($choice) || (int) $choice < 0 || (int) $choice >= $count || ($bioLink->pollVotes()->count() >= 100000)) {
            return $back;
        }
        if (! $request->attributes->get('hop.embed') && ! app(UserAgentParser::class)->parse($request->userAgent())['bot']
            && ! $bioLink->pollVotes()->whereIn('voter_hash', BioPollVote::voterHashes($request->ip(), $request->userAgent()))->exists()) {
            // The browser name is the visitor's to choose, so one network has a daily share: a new name is not an endless supply of votes.
            $key = 'bio-poll-day:'.$bioLink->id.':'.ClientNetwork::hash($request->ip());
            if (RateLimiter::tooManyAttempts($key, self::DAILY_VOTES_PER_NETWORK)) {
                return $back->withErrors(['poll' => __('Too many attempts. Try again later.')], 'poll_'.$bioLink->public_id);
            }
            RateLimiter::hit($key, 86400);
            try {
                $bioLink->pollVotes()->create(['option_index' => (int) $choice, 'voter_hash' => BioPollVote::voterHash($request->ip(), $request->userAgent())]);
            } catch (UniqueConstraintViolationException) {
                // already voted from this device
            }
        }

        return $back;
    }

    /** Where a visit came from, set by ?src= on the page address and carried to the clicks as ?s= */
    public const SOURCES = ['qr', 'nfc', 'pwa'];

    public const MAX_LEADS_PER_FORM = 5000;

    /**
     * What one network can add in a day to one poll and to one form. Phones on one carrier share an address, so these leave
     * room for them. At 50 a day and the usual 90 days of keeping entries, one address cannot fill a form (MAX_LEADS_PER_FORM).
     */
    public const DAILY_VOTES_PER_NETWORK = 100;

    public const DAILY_LEADS_PER_NETWORK = 50;

    /** POST /b/form/{public_id}: stores one entry of a form block, then goes back to the page with a thank-you. */
    public function submitForm(Request $request, BioLink $bioLink, TurnstileService $turnstile)
    {
        $bioPage = $bioLink->bioPage;
        if ($bioLink->type !== 'form' || ! $bioLink->is_active || $bioLink->archived_at || ! $bioLink->isLive() || ! $this->isVisible($bioPage)) {
            abort(404);
        }
        if ($this->needsPassword($bioPage) || $this->needsAgeCheck($bioPage)) {
            return $this->toPage(request(), $bioPage->slug, 302);
        }
        $back = $this->toPage($request, $bioPage->slug.'#form-'.$bioLink->public_id);
        // a hidden field only bots fill in: act as if it worked
        if ($request->filled('website')) {
            return $back->with('form_sent', $bioLink->public_id);
        }
        $key = 'bio-form:'.$bioLink->id.':'.ClientNetwork::hash($request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return $back->withErrors(['form' => __('Too many attempts. Try again later.')], 'form_'.$bioLink->public_id)->withInput();
        }
        RateLimiter::hit($key, 600);
        if (! $turnstile->verify($request->input('cf-turnstile-response'), $request->ip())) {
            return $back->withErrors(['form' => TurnstileService::message()], 'form_'.$bioLink->public_id)->withInput();
        }
        $fields = $bioLink->formFields();
        $rules = [
            'name' => ($fields['name'] ?? false) ? 'required|string|max:100' : 'nullable|string|max:100',
            'email' => ($fields['email'] ?? false) ? 'required|email|max:150' : 'nullable|email|max:150',
            'phone' => ($fields['phone'] ?? false) ? ['required', 'string', 'max:30', 'regex:/^\+?[0-9 ().-]{6,30}$/'] : ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ().-]{6,30}$/'],
            'consent' => 'accepted',
        ];
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return $back->withErrors($validator, 'form_'.$bioLink->public_id)->withInput();
        }
        $day = 'bio-form-day:'.$bioLink->id.':'.ClientNetwork::hash($request->ip());
        if (RateLimiter::tooManyAttempts($day, self::DAILY_LEADS_PER_NETWORK)) {
            return $back->withErrors(['form' => __('Too many attempts. Try again later.')], 'form_'.$bioLink->public_id)->withInput();
        }
        if ($bioLink->leads()->count() >= self::MAX_LEADS_PER_FORM) {
            return $back->withErrors(['form' => __('This form is not taking more entries right now.')], 'form_'.$bioLink->public_id)->withInput();
        }
        $data = $validator->validated();
        $lead = $bioLink->leads()->create([
            'name' => isset($fields['name']) ? ($data['name'] ?? null) : null,
            'email' => isset($fields['email']) ? ($data['email'] ?? null) : null,
            'phone' => isset($fields['phone']) ? ($data['phone'] ?? null) : null,
            'ip_hash' => VisitorHash::daily($request->ip()),
        ]);
        RateLimiter::hit($day, 86400);
        Webhooks::leadCreated($bioLink, $lead);

        return $back->with('form_sent', $bioLink->public_id);
    }

    protected function needsPin(BioLink $bioLink): bool
    {
        $pin = (string) ($bioLink->settings['pin'] ?? '');

        return $pin !== '' && ! session("bio_link_unlocked_{$bioLink->id}");
    }

    /** POST /b/click/{public_id}/pin: checks the link's PIN, remembers it for the session, then moves on to the click route with a normal navigation. */
    public function pin(Request $request, BioLink $bioLink)
    {
        $pin = (string) ($bioLink->settings['pin'] ?? '');
        if ($pin === '' || ! $bioLink->is_active || ! $this->isVisible($bioLink->bioPage)) {
            abort(404);
        }
        $key = 'bio-link-pin:'.$bioLink->id.':'.ClientNetwork::hash($request->ip());
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return response()->view('bio::link-pin', compact('bioLink'))->withErrors(['pin' => __('Too many attempts. Try again later.')]);
        }
        RateLimiter::hit($key, 600);
        if (! hash_equals($pin, (string) $request->input('pin'))) {
            return view('bio::link-pin', compact('bioLink'))->withErrors(['pin' => __('Wrong PIN.')]);
        }
        RateLimiter::clear($key);
        session(["bio_link_unlocked_{$bioLink->id}" => true]);

        // Not a redirect: browsers apply the page's form-action CSP to every redirect after a form post, so a 303 that ends
        // on the external destination is blocked. A plain page that moves on with a normal navigation is not.
        return response()->view('bio::link-pin', ['bioLink' => $bioLink, 'unlocked' => true]);
    }

    /**
     * Counts a visit once a day per visitor, with the click rules: the de-duplication cookie when the visitor has one,
     * else address and browser; crawlers and pages in privacy mode are not counted; at most 20 counted visits per address.
     */
    protected function countView(BioPage $bioPage, Request $request): void
    {
        if ($request->isMethod('HEAD') || $bioPage->privacy_mode || app(UserAgentParser::class)->parse($request->userAgent())['bot']) {
            return;
        }
        $ipAddress = $request->ip();
        $visitorId = $this->visitorId();
        $dedupKey = 'bio_view:'.$bioPage->id.':'.($visitorId ?? sha1(VisitorHash::make($ipAddress).'|'.$request->userAgent()));
        $ipKey = "bio_view_ip:{$bioPage->id}:".VisitorHash::make($ipAddress);
        if (RateLimiter::tooManyAttempts($ipKey, self::COUNTED_VIEWS_PER_IP) || ! Cache::add($dedupKey, true, now()->addDay())) {
            return;
        }
        RateLimiter::hit($ipKey, 86400);
        $bioPage->incrementViews();
    }

    /**
     * Verify a submitted bio-page password against the stored value.
     *
     * Supports hashed passwords (Hash::check) and falls back to a
     * constant-time comparison for legacy plaintext rows.
     */
    protected function passwordMatches(?string $input, ?string $stored): bool
    {
        if ($input === null || $stored === null || $stored === '') {
            return false;
        }
        if (Str::startsWith($stored, ['$2y$', '$2a$', '$2b$', '$argon2i$', '$argon2id$'])) {
            return Hash::check($input, $stored);
        }

        return hash_equals($stored, $input);
    }
}
