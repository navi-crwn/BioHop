<?php

namespace Hop\Bio\Http\Controllers;

use App\Helpers\SocialUrlHelper;
use App\Http\Controllers\Controller;
use App\Models\AbuseFlag;
use App\Support\BioLimits;
use App\Support\CssValue;
use App\Support\Moderation;
use App\Support\Reminders;
use App\Support\ReservedSlugs;
use App\Support\UnusedUploads;
use Carbon\Carbon;
use Hop\Bio\Contracts\UrlSafety;
use Hop\Bio\Models\BioClick;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\BioRevisions;
use Hop\Bio\Support\BioThemes;
use Hop\Bio\Support\BioUploads;
use Hop\Bio\Support\Brands;
use Hop\Bio\Support\EditorTab;
use Hop\Bio\Support\ImageOptimizer;
use Hop\Bio\Support\LinktreeImport;
use Hop\Bio\Support\NoteKeys;
use Hop\Bio\Support\PictureData;
use Hop\Bio\Support\PixelHopMedia;
use Hop\Bio\Support\SlugHold;
use Hop\Bio\Support\StorableDate;
use Hop\Bio\Support\SvgSanitizer;
use Hop\Bio\Support\UploadLedger;
use Hop\Bio\Support\UploadLimits;
use Hop\Bio\Support\Webhooks;
use Hop\Safety\UrlGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BioPageController extends Controller
{
    private const ANALYTICS_RANGES = [7, 30];

    public function index()
    {
        $bioPages = auth()->user()->bioPages()->withCount('links')->with('links:id,bio_page_id')->latest()->get();
        $home = self::dashboardHome($bioPages);
        // The setup checklist is a reminder card: hidden for seven days after "Hide", and for good once every step is done.
        $checklist = $home['checklist'];
        $checklistHidden = $checklist !== null
            && Reminders::hidden((int) auth()->id(), 'setup-checklist', $checklist['done'] >= count($checklist['items']));

        // Pages a moderator switched off: no Duplicate button (the copy would escape the lock) and the right badge.
        $moderation = $bioPages->mapWithKeys(fn (BioPage $page) => [$page->id => Moderation::forOwner($page)])->all();

        $uploads = UploadLedger::notice((int) auth()->id());

        return view('bio::index', compact('bioPages', 'checklistHidden', 'moderation', 'uploads') + $home);
    }

    /** The button on My pages: removes this member's files that the last daily check found on no page, after looking again. */
    public function cleanUploads(Request $request)
    {
        $paths = DB::table('bio_uploads')->where('user_id', $request->user()->id)->whereNotNull('unused_since')->orderBy('id')->limit(200)->pluck('path');
        foreach ($paths as $path) {
            if (UnusedUploads::remove($path)) {
                UploadLedger::forget($path);
            } else {
                DB::table('bio_uploads')->where('path', $path)->update(['unused_since' => null]);
            }
        }

        return redirect()->route('bio.index')->with('success', __('Unused files removed.'));
    }

    /**
     * Numbers for the dashboard home: clicks per day for the last 14 days (this week against last week,
     * and a 7-day line per page) and the setup checklist of the newest page. Views are a plain counter,
     * so the week figures are clicks: the logs we keep (30 days).
     *
     * @return array{weekClicks:int, weekDelta:int|null, week:array<int,int>, perPage:array<int,array<int,int>>, checklist:?array{page:BioPage, items:array<int,array{key:string,label:string,done:bool,tab:string}>, done:int}}
     */
    public static function dashboardHome($bioPages): array
    {
        $linkToPage = [];
        foreach ($bioPages as $page) {
            foreach ($page->links as $link) {
                $linkToPage[$link->id] = $page->id;
            }
        }
        $perDay = [];  // page id => day offset (0 = today) => clicks
        $since = now()->startOfDay()->subDays(13);
        if ($linkToPage !== []) {
            $rows = BioClick::query()->whereIn('bio_link_id', array_keys($linkToPage))->where('clicked_at', '>=', $since)
                ->selectRaw('bio_link_id, DATE(clicked_at) as day, COUNT(*) as n')->groupBy('bio_link_id', 'day')->get();
            foreach ($rows as $row) {
                $offset = (int) now()->startOfDay()->diffInDays(Carbon::parse($row->day)->startOfDay(), true);
                $perDay[$linkToPage[$row->bio_link_id]][$offset] = ($perDay[$linkToPage[$row->bio_link_id]][$offset] ?? 0) + (int) $row->n;
            }
        }
        $week = array_fill(0, 7, 0);
        $thisWeek = $lastWeek = 0;
        $perPage = [];
        foreach ($bioPages as $page) {
            $line = [];
            for ($i = 6; $i >= 0; $i--) {
                $n = $perDay[$page->id][$i] ?? 0;
                $line[] = $n;
                $week[6 - $i] += $n;
                $thisWeek += $n;
            }
            for ($i = 7; $i <= 13; $i++) {
                $lastWeek += $perDay[$page->id][$i] ?? 0;
            }
            $perPage[$page->id] = $line;
        }
        $checklist = null;
        if ($first = $bioPages->first()) {
            $items = [
                ['key' => 'avatar', 'label' => __('Add a profile picture'), 'done' => (bool) $first->avatar_url, 'tab' => 'profile'],
                ['key' => 'bio', 'label' => __('Write a short bio'), 'done' => trim((string) $first->bio) !== '', 'tab' => 'profile'],
                ['key' => 'link', 'label' => __('Add your first link'), 'done' => $first->links_count > 0, 'tab' => 'links'],
                ['key' => 'socials', 'label' => __('Add your social icons'), 'done' => collect($first->social_links ?? [])->contains(fn ($s) => trim((string) (($s['value'] ?? '') ?: ($s['url'] ?? ''))) !== ''), 'tab' => 'socials'],
                ['key' => 'design', 'label' => __('Pick a theme or your own colours'), 'done' => ($first->theme && $first->theme !== 'default') || $first->headerLayout() !== 'classic' || (string) $first->background_value !== '' || ! in_array($first->font_family, [null, '', 'default', 'inter'], true), 'tab' => 'appearance'],
                ['key' => 'publish', 'label' => __('Publish the page'), 'done' => (bool) $first->is_published, 'tab' => 'settings'],
            ];
            $checklist = ['page' => $first, 'items' => $items, 'done' => count(array_filter($items, fn ($i) => $i['done']))];
        }

        return [
            'weekClicks' => $thisWeek,
            'weekDelta' => $lastWeek > 0 ? (int) round(($thisWeek - $lastWeek) / $lastWeek * 100) : null,
            'week' => $week,
            'perPage' => $perPage,
            'checklist' => $checklist,
        ];
    }

    public function create(Request $request)
    {
        // The wizard builds a finished page in five steps; ?classic=1 keeps the plain form.
        if ($request->boolean('classic')) {
            return view('bio::create');
        }

        return view('bio::create-wizard', [
            'platforms' => collect(Brands::platforms())->only(self::WIZARD_PLATFORMS)->map(fn ($p, $id) => ['id' => $id, 'name' => $p['name'], 'color' => $p['color'] ?? '#6b7280', 'placeholder' => $p['placeholder'] ?? ''])->values(),
            'hosts' => array_map(fn ($id) => Brands::platforms()[$id]['name'], self::brandHosts(Brands::platforms())),
            'palettes' => self::WIZARD_PALETTES,
            'themes' => collect(self::WIZARD_THEMES)->mapWithKeys(fn ($id) => [$id => array_intersect_key(BioThemes::picker()[$id] ?? [], array_flip(['name', 'background', 'text', 'bio', 'link_bg', 'link_text']))])->filter()->all(),
            'looks' => ['none' => BioThemes::plain()] + array_map(fn ($id) => config('bio-themes.presets.'.$id), self::GOAL_THEMES),
            'slugMin' => BioLimits::slugMin(auth()->user()),
            'atLimit' => auth()->user()->bioPages()->count() >= BioLimits::maxPages(),
            'max' => BioLimits::maxPages(),
        ]);
    }

    /** The themes the wizard's last step offers next to the plain colours; the editor has them all. */
    public const WIZARD_THEMES = ['dark', 'minimal', 'ocean', 'sunset', 'forest', 'galaxy', 'pastel', 'midnight'];

    /** The look a goal starts with, until the member picks colours or a theme. */
    public const GOAL_THEMES = ['creator' => 'galaxy', 'business' => 'minimal-light', 'personal' => 'sunset'];

    /** The platforms the wizard offers first; everything else can be added in the editor. */
    public const WIZARD_PLATFORMS = ['instagram', 'whatsapp', 'tiktok', 'youtube', 'website', 'spotify', 'threads', 'facebook', 'x', 'telegram', 'email', 'linkedin'];

    /** Wallpaper and button pairs the wizard offers: [wallpaper, button, button text]. */
    public const WIZARD_PALETTES = [
        ['#2b1120', '#f4c7d6', '#2b1120'], ['#1f2a14', '#d6e8a8', '#1f2a14'], ['#f6d6e8', '#5b1f47', '#ffffff'], ['#f8dcc4', '#8a3b12', '#ffffff'],
        ['#1a120c', '#e8c39e', '#1a120c'], ['#dfe8c8', '#2f4a1c', '#ffffff'], ['#0b1b2b', '#9ad0ff', '#0b1b2b'], ['#ffffff', '#111111', '#ffffff'],
        ['#000000', '#ffffff', '#000000'], ['#eef2ff', '#4f46e5', '#ffffff'],
    ];

    /** One request from the wizard: a page with its socials, first links, profile and colours. */
    public function storeWizard(Request $request)
    {
        if (auth()->user()->bioPages()->count() >= BioLimits::maxPages()) {
            return response()->json(['message' => __('You have reached the maximum limit of :max bio pages.', ['max' => BioLimits::maxPages()])], 422);
        }
        self::lowerSlug($request);
        $validated = $request->validate([
            'slug' => $this->slugRules(),
            'title' => 'required|string|max:'.BioPage::TITLE_MAX,
            'bio' => 'nullable|string|max:'.BioPage::BIO_MAX,
            'goal' => 'nullable|in:creator,business,personal',
            'platforms' => 'nullable|array|max:'.BioPage::SOCIAL_MAX,
            'platforms.*.platform' => 'required_with:platforms|string|max:40',
            'platforms.*.value' => 'nullable|string|max:255',
            'links' => 'nullable|array|max:10',
            'links.*' => 'nullable|string|max:500',
            'palette' => 'nullable|integer|min:0|max:'.(count(self::WIZARD_PALETTES) - 1),
            'theme' => ['nullable', 'string', Rule::in(self::WIZARD_THEMES)],
            'avatar_shape' => 'nullable|in:circle,rounded,square',
            'avatar' => 'nullable|image|max:'.UploadLimits::kb('avatar'),
            'content_warning' => 'nullable|in:none,sensitive,adult',
        ], UploadLimits::messages('avatar', 'avatar'));
        $this->assertSafeContent($validated);
        $safety = app(UrlSafety::class);
        $brands = Brands::platforms();
        $socials = [];
        foreach ($validated['platforms'] ?? [] as $i => $social) {
            $platform = $social['platform'];
            $value = trim((string) ($social['value'] ?? ''));
            if (! isset($brands[$platform]) || $value === '') {
                continue;
            }
            $url = SocialUrlHelper::buildUrl($platform, $value);
            if ($safety->scheme($url) !== null && ($reason = $safety->rejectionReason($url, '', UrlSafety::BIO_SCHEMES))) {
                throw ValidationException::withMessages(["platforms.{$i}.value" => $reason]);
            }
            $socials[] = ['platform' => $platform, 'value' => $value, 'enabled' => true];
        }
        $links = [];
        foreach (array_filter($validated['links'] ?? [], fn ($u) => trim((string) $u) !== '') as $i => $url) {
            $url = trim($url);
            if (! preg_match('#^https?://#i', $url)) {
                $url = 'https://'.$url;
            }
            if ($reason = $safety->rejectionReason($url) ?? Moderation::refusal(new BioLink(['type' => 'link', 'url' => $url]), auth()->id())) {
                throw ValidationException::withMessages(["links.{$i}" => $reason]);
            }
            $brand = self::brandForUrl($url, $brands);
            $links[] = ['url' => $url, 'brand' => $brand, 'title' => $brand ? $brands[$brand]['name'] : self::hostTitle($url)];
        }
        // A named theme wins over a palette; neither means "theme by goal".
        $palette = ! isset($validated['theme']) && isset($validated['palette']) ? self::WIZARD_PALETTES[(int) $validated['palette']] : null;
        $goalTheme = self::GOAL_THEMES[$validated['goal'] ?? ''] ?? 'default';

        // A palette sets every colour by hand; "Theme by goal" leaves them to the theme (the columns keep
        // their defaults: background_type is NOT NULL, so it must not be set to null).
        $colours = $palette ? [
            'theme' => 'none',
            'background_type' => 'solid',
            'background_value' => $palette[0],
            'background_color' => $palette[0],
            'link_bg_color' => $palette[1],
            'link_text_color' => $palette[2],
            'button_bg_color' => $palette[1],
            'button_text_color' => $palette[2],
            'text_color' => $palette[1],
            'title_color' => $palette[1],
            'bio_color' => $palette[1],
        ] : ['theme' => $validated['theme'] ?? $goalTheme];

        // The picture is stored before the page exists: a picture refused here (too many pixels) must not leave
        // a page without it behind, holding the address and one of the member's pages.
        $avatar = $request->hasFile('avatar') ? UploadLedger::add($request->user()->id, $this->storeImageOrSvg($request, 'avatar', 'avatars'), 'avatar') : null;
        $bioPage = self::wholePage($avatar, function () use ($validated, $colours, $socials, $avatar, $links) {
            $bioPage = auth()->user()->bioPages()->create([
                'slug' => $validated['slug'],
                'title' => $validated['title'],
                'bio' => $validated['bio'] ?? null,
                'content_warning' => $validated['content_warning'] ?? 'none',
                'is_adult_content' => ($validated['content_warning'] ?? 'none') === 'adult',
                ...$colours,
                'social_links' => $socials,
                'button_shape' => 'pill',
                'avatar_shape' => $validated['avatar_shape'] ?? 'circle',
                'avatar_url' => $avatar,
            ]);
            foreach ($links as $i => $link) {
                $bioPage->links()->create(['type' => 'link', 'title' => $link['title'], 'url' => $link['url'], 'brand' => $link['brand'], 'order' => $i, 'is_active' => true]);
            }

            return $bioPage;
        });

        session()->flash('bio_indexing_notice', true);

        return response()->json(['success' => true, 'redirect' => route('bio.edit', $bioPage), 'url' => public_url('b/'.$bioPage->slug)]);
    }

    /**
     * A page together with its blocks, or nothing: a request that breaks off halfway must not leave an empty page that
     * holds the address and one of the member's pages. The picture stored for it goes too.
     */
    private static function wholePage(?string $picture, \Closure $make): BioPage
    {
        try {
            return self::orTaken(fn () => DB::transaction($make));
        } catch (\Throwable $e) {
            BioUploads::deleteIfUnused($picture);
            throw $e;
        }
    }

    /**
     * Two requests at the same moment can both find an address free; the database lets one of them have it. The other
     * one gets the answer it would have had a moment later: taken.
     */
    private static function orTaken(\Closure $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException $e) {
            // SQLite names the column (bio_pages.slug), MariaDB the index (bio_pages_slug_unique).
            throw preg_match('/bio_pages[._]slug/', (string) $e->getPrevious()?->getMessage())
                ? ValidationException::withMessages(['slug' => __('validation.unique', ['attribute' => __('validation.attributes.slug')])])
                : $e;
        }
    }

    /** Page addresses are lower case. Anything that is not text is left for the rules to refuse. */
    private static function lowerSlug(Request $request): void
    {
        if (is_string($request->input('slug'))) {
            $request->merge(['slug' => strtolower($request->input('slug'))]);
        }
    }

    public function importForm()
    {
        return view('bio::import', ['slugMin' => BioLimits::slugMin(auth()->user())]);
    }

    /** Reads a public Linktree page into a new draft page: title, bio, picture, links, groups, headers and social icons. */
    public function import(Request $request)
    {
        if (auth()->user()->bioPages()->count() >= BioLimits::maxPages()) {
            return back()->withInput()->withErrors(['linktree' => __('You have reached the maximum limit of :max bio pages.', ['max' => BioLimits::maxPages()])]);
        }
        self::lowerSlug($request);
        $validated = $request->validate([
            'linktree' => 'required|string|max:200',
            'slug' => $this->slugRules(),
        ]);
        $username = LinktreeImport::username($validated['linktree']);
        if (! $username) {
            return back()->withInput()->withErrors(['linktree' => __('Enter your Linktree address, like linktr.ee/yourname.')]);
        }
        try {
            $page = LinktreeImport::fetch($username);
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['linktree' => $e->getMessage()]);
        }
        $safety = app(UrlSafety::class);
        $brands = Brands::platforms();
        $socials = [];
        foreach ($page['socials'] as $social) {
            $url = SocialUrlHelper::buildUrl($social['platform'], $social['value']);
            if (! NoteKeys::holds($social['value']) && ($safety->scheme($url) === null || ! $safety->rejectionReason($url, '', UrlSafety::BIO_SCHEMES))) {
                $socials[] = ['platform' => $social['platform'], 'value' => $social['value'], 'enabled' => true];
            }
        }
        // Downloaded first: this can take seconds, and a request cut off there must not leave half a page.
        $picture = LinktreeImport::storePicture($page['picture'], $request->user()->id);
        $order = 0;
        $skipped = 0;
        $tooMany = 0;
        $maxBlocks = BioLimits::maxBlocks();
        $bioPage = self::wholePage($picture, function () use ($validated, $page, $socials, $picture, $safety, $brands, $maxBlocks, &$order, &$skipped, &$tooMany) {
            $bioPage = auth()->user()->bioPages()->create([
                'slug' => $validated['slug'],
                'title' => NoteKeys::scrub($page['title']),
                'bio' => $page['bio'] === null ? null : NoteKeys::scrub($page['bio']),
                'theme' => 'default',
                'social_links' => $socials,
                'is_published' => false,
                'content_warning' => 'none',
                ...($picture ? ['avatar_url' => $picture] : []),
            ]);
            $make = function (array $link, string $type) use ($bioPage, $safety, $brands, $maxBlocks, &$order, &$skipped, &$tooMany) {
                if ($order >= $maxBlocks) {
                    $tooMany++;

                    return;
                }
                if ($link['url'] && (NoteKeys::holds($link['url']) || $safety->rejectionReason($link['url'])
                    || Moderation::holdsAddress((int) $bioPage->user_id, [$link['url']]))) {
                    $skipped++;

                    return;
                }
                $bioPage->links()->create([
                    'type' => $type,
                    'title' => Str::limit(NoteKeys::scrub($link['title'] ?: ($link['url'] ? self::hostTitle($link['url']) : '')), 100, ''),
                    'url' => $link['url'],
                    'brand' => $link['url'] ? self::brandForUrl($link['url'], $brands) : null,
                    'thumbnail_url' => $link['thumbnail'] ?? null,
                    'order' => $order++,
                    'is_active' => true,
                    'settings' => $type === 'collection' ? ['layout' => 'stack'] : null,
                ]);
            };
            foreach ($page['links'] as $link) {
                $make($link, $link['type']);
                foreach ($link['children'] as $child) {
                    $make($child + ['children' => []], 'link');
                }
            }

            return $bioPage;
        });
        $count = $bioPage->links()->count();
        $message = __('Imported from linktr.ee/:name. Blocks: :links, social icons: :socials. The page stays a draft until you publish it.', ['links' => $count, 'socials' => count($socials), 'name' => $page['username']]);
        if ($skipped) {
            $message .= ' '.trans_choice(':count link was left out because its address is blocked here.|:count links were left out because their addresses are blocked here.', $skipped, ['count' => $skipped]);
        }
        if ($tooMany) {
            $message .= ' '.trans_choice(':count link was left out because a page can have at most :max blocks.|:count links were left out because a page can have at most :max blocks.', $tooMany, ['count' => $tooMany, 'max' => $maxBlocks]);
        }

        return redirect()->route('bio.edit', $bioPage)->with('success', $message)->with('bio_indexing_notice', true);
    }

    /** @return array<string, string> host => brand id, the well-known ones first; the wizard's preview uses the same list */
    public static function brandHosts(array $brands): array
    {
        // hosts whose placeholder is a handle rather than an address
        $hosts = array_filter(['youtube.com' => 'youtube', 'youtu.be' => 'youtube', 'instagram.com' => 'instagram', 'tiktok.com' => 'tiktok', 'x.com' => 'x', 'twitter.com' => 'x',
            'facebook.com' => 'facebook', 'fb.com' => 'facebook', 'threads.net' => 'threads', 'threads.com' => 'threads', 'open.spotify.com' => 'spotify', 'spotify.com' => 'spotify',
            'linkedin.com' => 'linkedin', 't.me' => 'telegram', 'telegram.me' => 'telegram', 'wa.me' => 'whatsapp', 'whatsapp.com' => 'whatsapp', 'github.com' => 'github',
            'twitch.tv' => 'twitch', 'pinterest.com' => 'pinterest', 'snapchat.com' => 'snapchat', 'discord.gg' => 'discord', 'discord.com' => 'discord', 'soundcloud.com' => 'soundcloud',
            'medium.com' => 'medium', 'substack.com' => 'substack', 'behance.net' => 'behance', 'dribbble.com' => 'dribbble', 'patreon.com' => 'patreon', 'gumroad.com' => 'gumroad', 'etsy.com' => 'etsy', 'shopee.co.id' => 'shop', 'tokopedia.com' => 'shop'], fn ($id) => isset($brands[$id]));
        foreach ($brands as $id => $brand) {
            $of = preg_replace('/^(www|m)\./', '', strtolower((string) parse_url($brand['placeholder'] ?? '', PHP_URL_HOST)));
            if ($of !== '') {
                $hosts[$of] ??= $id;
            }
        }

        return $hosts;
    }

    /** The brand whose placeholder host matches the address, so "youtube.com/@x" becomes a YouTube button. */
    public static function brandForUrl(string $url, array $brands): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^(www|m|mobile)\./', '', $host);
        if ($host === '') {
            return null;
        }
        foreach (self::brandHosts($brands) as $of => $id) {
            if ($host === $of || str_ends_with($host, '.'.$of)) {
                return $id;
            }
        }

        return null;
    }

    /** A readable name for an address with no known brand: the site's own label, "nadia-draws.carrd.co" becomes "Nadia Draws". */
    public static function hostTitle(string $url): string
    {
        $host = preg_replace('/^(www|m)\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
        $parts = array_values(array_filter(explode('.', $host)));
        array_pop($parts); // the top-level domain
        if (count($parts) > 1 && in_array(end($parts), ['co', 'com', 'net', 'org', 'ac', 'or', 'go', 'gov', 'edu'], true)) {
            array_pop($parts); // a generic second level, as in example.co.id
        }
        $label = $parts[0] ?? 'link';
        if (count($parts) > 1 && in_array($label, ['shop', 'store', 'blog', 'app', 'link', 'go', 'web', 'my', 'pages', 'site'], true)) {
            $label = $parts[1];
        }

        return Str::title(str_replace(['-', '_'], ' ', $label)) ?: 'Link';
    }

    public function checkSlug(Request $request)
    {
        // Same rules as store() and update(), so "available" here means saving will accept it.
        $current = $request->filled('current') && is_string($request->input('current')) ? $request->user()->bioPages()->where('slug', $request->input('current'))->first() : null;
        $slug = strtolower(is_string($request->input('slug')) ? $request->input('slug') : '');
        $validator = validator(['slug' => $slug], ['slug' => $this->slugRules($current)]);

        return response()->json(['available' => $validator->passes(), 'message' => $validator->errors()->first('slug')]);
    }

    /**
     * Validation for a bio page slug; $current is the page being renamed, if any.
     * Members need at least `shortener.bio_slug_min_length` characters; LinkHop's
     * own admin accounts may keep shorter brand slugs. Existing short slugs stay valid.
     */
    private function slugRules(?BioPage $current = null): array
    {
        $min = BioLimits::slugMin(auth()->user());

        return [
            'bail',
            'required',
            'string',
            'max:20',
            fn ($attribute, $value, $fail) => is_string($value) && ! preg_match(BioLimits::SLUG_REGEX, $value)
                ? $fail(BioLimits::slugFormatMessage()) : null,
            fn ($attribute, $value, $fail) => $value !== $current?->slug && strlen((string) $value) < $min
                ? $fail(__('Use at least :min letters or numbers.', ['min' => $min])) : null,
            Rule::unique('bio_pages', 'slug')->ignore($current?->id),
            SlugHold::rule(auth()->id(), $current?->slug),
            // Reserved words are refused for new slugs; an existing slug is left alone.
            ReservedSlugs::rule($current?->slug),
        ];
    }

    private function handleQrImage($settings, int $userId)
    {
        if (is_string($settings['image'] ?? null) && str_starts_with($settings['image'], 'data:image')) {
            $base64Image = $settings['image'];
            if (preg_match('/^data:image\/(\w+);base64,/', $base64Image, $type)) {
                $data = substr($base64Image, strpos($base64Image, ',') + 1);
                $extension = strtolower($type[1]);
                $data = base64_decode($data, true);
                $size = $data === false ? false : @getimagesizefromstring($data);
                ImageOptimizer::assertFits($size, 'qr_settings.image');
                // Only store real images up to 1 MB, without what they say about place and camera.
                $clean = in_array($extension, ['jpg', 'jpeg', 'gif', 'png', 'webp']) && $data !== false && strlen($data) <= 1048576 && $size ? PictureData::strip($data) : null;
                if ($clean !== null) {
                    $filename = 'qr-logos/'.uniqid().'.'.$extension;
                    Storage::disk('public')->put($filename, $clean);
                    UploadLedger::add($userId, $filename, 'qr_settings.image');
                    $settings['image'] = '/storage/'.$filename;
                }
            }
        }

        return $settings;
    }

    /**
     * Delete an uploaded bio file once nothing references it any more. Paths can
     * come from user input or be shared by duplicated pages, so never delete a
     * file another page or block still uses.
     */
    /**
     * Every uploaded file a page and its blocks point at.
     *
     * @return array<int, string|null>
     */
    /**
     * Reject abusive page text and unsafe social link values.
     */
    private function assertSafeContent(array $data, ?BioPage $page = null): void
    {
        NoteKeys::assertNone($data);
        $safety = app(UrlSafety::class);
        $errors = [];
        $text = implode(' ', array_filter([$data['slug'] ?? null, $data['title'] ?? null, $data['bio'] ?? null, $data['seo_title'] ?? null, $data['seo_description'] ?? null]));
        if ($text !== '' && array_intersect($safety->assess(null, $text)['signals'], config('safety.block_categories', [])) !== []) {
            $errors['title'] = __('This content is not allowed due to our security policy.');
        }
        // Every address the page would link to after this save, of the fields that are being saved. The editor sends only what
        // changed, so the floating button's type or address can be the one already on the page.
        $after = (new BioPage)->forceFill(Arr::only($data, ['social_links', 'fallback_url', 'footer_url', 'fab_type', 'fab_url']) + [
            'fab_type' => $page?->fab_type, 'fab_url' => $page?->fab_url,
        ]);
        foreach ($after->destinations() as $field => $url) {
            if (($field !== 'fab_url' || Arr::hasAny($data, ['fab_type', 'fab_url'])) && $reason = $safety->rejectionReason($url, '', UrlSafety::BIO_SCHEMES)) {
                $errors[$field] = $reason;
            }
        }
        // A custom button also refuses what the page would leave out (javascript:). An address without a scheme is left out too,
        // and a WhatsApp number stays usable when switching; saved together with "custom" it is refused, so the member hears about it.
        if (Arr::hasAny($data, ['fab_type', 'fab_url']) && $after->fab_type === 'custom' && ! empty($after->fab_url)
            && (isset($data['fab_type'], $data['fab_url']) || $safety->scheme($after->fab_url) !== null)
            && ($reason = $safety->rejectionReason($after->fab_url, '', UrlSafety::BIO_SCHEMES))) {
            $errors['fab_url'] = $reason;
        }
        if (! empty($data['webhook_url'])) {
            if ($reason = $safety->rejectionReason($data['webhook_url'])) {
                $errors['webhook_url'] = $reason;
            } elseif (! app(UrlGuard::class)->isSafe($data['webhook_url'])) {
                // our server must be able to reach it over the internet: no private or internal addresses
                $errors['webhook_url'] = __('This address is not reachable from the internet. Use a public https address.');
            }
        }
        // An uploaded background is a path on our own disk (bio-images/…); only an outside address is checked.
        // A picture picked from PixelHop is on a host the operator allowed (bio.pixelhop_hosts): not an outside address either.
        foreach (['background_image', 'cover_image', 'og_image', 'favicon'] as $field) {
            if (! empty($data[$field]) && ! str_starts_with($data[$field], '/')
                && ! preg_match('#^bio-images/[A-Za-z0-9._-]+$#', $data[$field])
                && ! (PixelHopMedia::enabled() && PixelHopMedia::isFileUrl($data[$field]))
                && ($reason = $safety->rejectionReason($data[$field]))) {
                $errors[$field] = $reason;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** The owner may raise the content warning a moderator set, not lower it. */
    private function assertKeepsMark(array $data, BioPage $page): void
    {
        if (! array_key_exists('content_warning', $data) && ! array_key_exists('is_adult_content', $data)) {
            return;
        }
        $wanted = array_key_exists('content_warning', $data) ? ($data['content_warning'] ?? 'none') : (empty($data['is_adult_content']) ? 'none' : 'adult');
        $mark = Moderation::markLevel($page->id);
        if (Moderation::isLower($wanted, $mark)) {
            throw ValidationException::withMessages(['content_warning' => self::markMessage($mark)]);
        }
    }

    public static function markMessage(string $mark): string
    {
        return ($mark === 'adult' ? __('A moderator marked this page as adult content, so you cannot lower the warning.') : __('A moderator marked this page as sensitive content, so you cannot lower the warning.'))
            .' '.__('Contact support if you think this is a mistake.');
    }

    public function store(Request $request)
    {
        if (auth()->user()->bioPages()->count() >= BioLimits::maxPages()) {
            return back()->withErrors(['slug' => __('You have reached the maximum limit of :max bio pages.', ['max' => BioLimits::maxPages()])]);
        }
        self::lowerSlug($request);
        $validated = $request->validate([
            'slug' => $this->slugRules(),
            'title' => 'required|string|max:'.BioPage::TITLE_MAX,
            'bio' => 'nullable|string|max:'.BioPage::BIO_MAX,
            'qr_settings' => 'nullable|json',
            'content_warning' => 'nullable|in:none,sensitive,adult',
            'warning_reason' => 'nullable|string|max:255',
        ]);
        $this->assertSafeContent($validated);
        $qrSettings = $request->filled('qr_settings') ? json_decode($request->qr_settings, true) : null;
        if ($qrSettings) {
            $qrSettings = $this->handleQrImage($qrSettings, (int) auth()->id());
        }
        $bioPage = self::orTaken(fn () => auth()->user()->bioPages()->create([
            'slug' => $validated['slug'],
            'title' => $validated['title'],
            'bio' => $validated['bio'] ?? null,
            'content_warning' => $validated['content_warning'] ?? 'none',
            'warning_reason' => $validated['warning_reason'] ?? null,
            'is_adult_content' => ($validated['content_warning'] ?? 'none') === 'adult',
            'theme' => 'default',
            'qr_settings' => $qrSettings,
        ]));

        return redirect()->route('bio.edit', $bioPage)->with('success', __('Your page has been created.'))->with('bio_indexing_notice', true);
    }

    public function edit(BioPage $bioPage)
    {
        $this->authorize('update', $bioPage);
        $bioPage->load(['links' => function ($query) {
            $query->orderBy('order')->orderBy('id')->withCount('leads');
        }]);
        $brands = Brands::platforms();

        // Use the new editor view
        return view('bio::editor.index', compact('bioPage', 'brands') + ['moderation' => Moderation::forOwner($bioPage)]);
    }

    public function update(Request $request, BioPage $bioPage)
    {
        $this->authorize('update', $bioPage);
        // Two editor tabs: the later save must not silently overwrite the earlier one (L2).
        if (! EditorTab::isCurrent($request, $bioPage, $request->input('base_updated_at'))) {
            return EditorTab::pageConflict();
        }
        BioRevisions::maybeSnapshot($bioPage);
        self::lowerSlug($request);
        // An uploaded file, an https picture address, or one of the member's own PixelHop pictures (the media picker).
        $image = ['bail', 'nullable', 'string', 'max:500', fn ($attribute, $value, $fail) => preg_match(CssValue::IMAGE, (string) $value)
            || (PixelHopMedia::enabled() && PixelHopMedia::isFileUrl($value)) ? null : $fail('validation.regex')->translate()];
        $validated = $request->validate([
            'slug' => ['sometimes', ...$this->slugRules($bioPage)],
            'title' => 'sometimes|required|string|max:'.BioPage::TITLE_MAX,
            'bio' => 'nullable|string|max:'.BioPage::BIO_MAX,
            'theme' => CssValue::keyword(50),
            'layout' => CssValue::keyword(50),
            'header_layout' => 'nullable|in:'.implode(',', BioPage::HEADER_LAYOUTS),
            'cover_image' => $image,
            'background_type' => 'nullable|in:color,gradient,image,solid',
            'background_value' => ['bail', 'nullable', 'string', 'max:500', fn ($attribute, $value, $fail) => CssValue::isBackground($value) ? null : $fail('Use a colour, a gradient or an uploaded image.')],
            'background_color' => CssValue::color(20),
            'background_gradient' => ['nullable', 'string', 'max:255', 'regex:'.CssValue::GRADIENT],
            'background_image' => $image,
            'text_color' => CssValue::color(50),
            'title_color' => CssValue::color(50),
            'bio_color' => CssValue::color(50),
            'link_bg_color' => CssValue::color(100),
            'link_text_color' => CssValue::color(50),
            'button_bg_color' => CssValue::color(100),
            'button_text_color' => CssValue::color(50),
            'button_shape' => 'nullable|in:rounded,square,pill,soft',
            'button_shadow' => 'nullable|in:none,soft,medium,hard',
            'header_bg_color' => ['bail', 'nullable', 'string', 'max:50', fn ($attribute, $value, $fail) => preg_match(CssValue::COLOR, (string) $value) || preg_match(CssValue::GRADIENT, (string) $value) ? null : $fail('Use a colour or a gradient.')],
            'font_family' => CssValue::keyword(50),
            'block_shape' => CssValue::keyword(20),
            'block_shadow' => CssValue::keyword(20),
            'social_icon_color' => CssValue::color(20),
            'social_placement' => 'nullable|in:top,bottom',
            'social_links' => 'nullable|array|max:'.BioPage::SOCIAL_MAX,
            'social_links.*' => 'required|array',
            'social_links.*.platform' => 'nullable|string',
            'social_links.*.value' => 'nullable|string',
            'social_links.*.enabled' => 'nullable|boolean',
            'socials' => 'nullable|array',
            'socials_position' => 'nullable|in:top,bottom',
            'social_icons_position' => 'nullable|in:below_bio,bottom_page',
            // 'rounded-sm' is what editors open in a browser tab before this fix still send: stored as 'rounded'.
            'avatar_shape' => 'nullable|in:circle,rounded,rounded-sm,square',
            // The blue "Verified" check is not a decoration a member picks: only an admin gives it (a page that has it keeps it).
            'badge' => ['nullable', Rule::in(array_merge(['star', 'crown', 'fire'], $bioPage->badge === 'verified' || auth()->user()?->isAdmin() ? ['verified'] : []))],
            'badge_color' => CssValue::color(20),
            'seo_title' => 'nullable|string|max:60',
            'seo_description' => 'nullable|string|max:160',
            'seo_noindex' => 'nullable|boolean',
            'custom_css' => ['bail', 'nullable', 'string', fn ($attribute, $value, $fail) => strlen($value) <= 65535 ? null : $fail(__('Custom CSS is too long. Keep it under :max KB.', ['max' => 64]))],
            'is_published' => 'nullable|boolean',
            'is_adult_content' => 'nullable|boolean',
            'content_warning' => 'nullable|in:none,sensitive,adult',
            'warning_reason' => 'nullable|string|max:255',
            'is_public' => 'nullable|boolean',
            'show_in_directory' => 'nullable|boolean',
            'hide_branding' => 'nullable|boolean',
            'auto_utm' => 'nullable|boolean',
            'privacy_mode' => 'nullable|boolean',
            'status_text' => 'nullable|string|max:60',
            // a time the database can keep
            'status_until' => ['nullable', 'date', new StorableDate],
            'webhook_url' => ['nullable', 'string', 'max:500', 'regex:#^https://#i'],
            'fab_type' => 'nullable|in:'.implode(',', BioPage::FAB_TYPES),
            'fab_label' => 'nullable|string|max:30',
            'fab_url' => 'nullable|string|max:500',
            'og_image' => $image,
            'favicon' => $image,
            'gtm_id' => ['nullable', 'regex:/^GTM-[A-Z0-9]{4,12}$/'],
            'fallback_url' => ['nullable', 'string', 'max:500', 'regex:#^https?://#i'],
            'footer_note' => 'nullable|string|max:200',
            'footer_url' => ['nullable', 'string', 'max:500', 'regex:#^(https?://|mailto:)#i'],
            'google_analytics_id' => 'nullable|string|max:50',
            'facebook_pixel_id' => 'nullable|string|max:50',
            'tiktok_pixel_id' => ['nullable', 'regex:/^[A-Z0-9]{20,30}$/'],
            'avatar' => 'nullable|image|max:'.UploadLimits::kb('avatar'),
            'avatar_url' => 'nullable|string|max:255',
            'password_enabled' => 'nullable|boolean',
            'password' => 'nullable|string|max:50',
            'allow_indexing' => 'nullable|boolean',
            'qr_settings' => 'nullable|array',
            'hover_effect' => CssValue::keyword(30),
            'background_animation' => CssValue::keyword(30),
        ], UploadLimits::messages('avatar', 'avatar'));
        if (($validated['avatar_shape'] ?? null) === 'rounded-sm') {
            $validated['avatar_shape'] = 'rounded';
        }
        $this->assertSafeContent($validated, $bioPage);
        // With custom CSS switched off, a page keeps what it has (it is not sent to visitors) but takes no new CSS.
        if (! empty($validated['custom_css']) && $validated['custom_css'] !== $bioPage->custom_css && ! BioLimits::allowCustomCss()) {
            throw ValidationException::withMessages(['custom_css' => __('Custom CSS is turned off on this site.')]);
        }
        if (! empty($validated['is_published']) && ! $bioPage->is_published && $lock = Moderation::standingLock('bio_page', $bioPage->id)) {
            throw ValidationException::withMessages(['is_published' => Moderation::reason($lock)]);
        }
        $this->assertKeepsMark($validated, $bioPage);
        // The avatar path is set by uploads only; clients may clear it but not point it elsewhere, except at one of
        // the member's own pictures in PixelHop (the media picker): an https address on an allowed PixelHop host.
        if (array_key_exists('avatar_url', $validated) && $validated['avatar_url'] !== null && $validated['avatar_url'] !== $bioPage->avatar_url
            && ! (PixelHopMedia::enabled() && PixelHopMedia::isFileUrl($validated['avatar_url']))) {
            unset($validated['avatar_url']);
        }
        $oldFiles = [$bioPage->avatar_url, $bioPage->background_image, $bioPage->background_value, $bioPage->cover_image, $bioPage->og_image, $bioPage->favicon, $bioPage->qr_settings['image'] ?? null, $bioPage->qr_settings['logo_url'] ?? null];
        if ($request->hasFile('avatar')) {
            $validated['avatar_url'] = UploadLedger::add($bioPage->user_id, ImageOptimizer::store($request->file('avatar'), 'avatars', null, 'avatar'), 'avatar');
        }
        // socials is cast to array on the model; encoding it here stored a JSON string inside JSON (L1).
        if (isset($validated['qr_settings'])) {
            $validated['qr_settings'] = $this->handleQrImage($validated['qr_settings'], $bioPage->user_id);
        }
        // Ensure theme is not null (database doesn't allow null)
        if (array_key_exists('theme', $validated) && $validated['theme'] === null) {
            $validated['theme'] = 'default';
        }
        // Protection without a password would protect nothing, and the owner would think it does.
        if (! empty($validated['password_enabled']) && blank($validated['password'] ?? null) && blank($bioPage->password)) {
            throw ValidationException::withMessages(['password' => __('Not protected yet: type a password. Until then everybody can open the page.')]);
        }
        // Hash bio-page password on write; never store plaintext. An empty
        // submission leaves the existing password untouched.
        if (array_key_exists('password', $validated)) {
            if (filled($validated['password'])) {
                $validated['password'] = Hash::make($validated['password']);
            } else {
                unset($validated['password']);
            }
        }
        if (array_key_exists('content_warning', $validated)) {
            $validated['is_adult_content'] = ($validated['content_warning'] === 'adult');
        } elseif (array_key_exists('is_adult_content', $validated)) {
            $validated['content_warning'] = $validated['is_adult_content'] ? 'adult' : 'none';
        }
        // Adult and sensitive pages are never offered to search engines: indexing cannot be switched on for them. A refused
        // switch says so; a page that became adult or sensitive in this very save (or already was, and still says yes from
        // the days when the default was yes) is simply stored as "no".
        $locked = ($validated['is_adult_content'] ?? $bioPage->is_adult_content)
            || ($validated['content_warning'] ?? ($bioPage->content_warning ?: 'none')) !== 'none';
        if ($locked && (! empty($validated['allow_indexing']) || $bioPage->allow_indexing)) {
            if (! empty($validated['allow_indexing']) && ! $bioPage->allow_indexing) {
                throw ValidationException::withMessages(['allow_indexing' => __('Pages with adult or sensitive content are not offered to search engines.')]);
            }
            $validated['allow_indexing'] = false;
        }
        if (array_key_exists('status_until', $validated)) {
            $validated['status_until'] = ! empty($validated['status_until']) ? Carbon::parse($validated['status_until'])->setTimezone(config('app.timezone')) : null;
        }
        $oldSlug = $bioPage->slug;
        self::orTaken(fn () => $bioPage->update($validated));
        if (! empty($bioPage->webhook_url) && ! $bioPage->webhook_secret) {
            $bioPage->forceFill(['webhook_secret' => Webhooks::newSecret()])->save();
        }
        // a password, content warning or new address changes whether a reader needs a session
        foreach (array_unique([$oldSlug, $bioPage->slug]) as $forgetSlug) {
            Cache::forget('bio-stateless:'.strtolower($forgetSlug));
        }
        BioUploads::deleteUnused($oldFiles);
        EditorTab::wrote($request, $bioPage);
        // Return JSON for AJAX requests
        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => __('Your changes are saved.'),
                'bioPage' => $bioPage->fresh(),
            ]);
        }

        return back()->with('success', __('Your changes are saved.'));
    }

    public function destroy(BioPage $bioPage)
    {
        $this->authorize('delete', $bioPage);
        $files = BioUploads::ofPage($bioPage);
        $bioPage->delete();
        BioUploads::deleteUnused($files);

        return redirect()->route('bio.index')->with('success', __('The page has been deleted.'));
    }

    public function analytics(BioPage $bioPage)
    {
        $this->authorize('view', $bioPage);
        // Only the ranges the page offers; click logs are kept 30 days (privacy policy).
        $days = (int) request('days', 30);
        $days = in_array($days, self::ANALYTICS_RANGES, true) ? $days : 30;
        // Whole days, the same ones for the chart and the lists, so their numbers add up.
        $links = $bioPage->links->pluck('id');
        $log = fn () => BioClick::query()->whereIn('bio_link_id', $links)->where('clicked_at', '>=', now()->startOfDay()->subDays($days - 1));
        $perDay = $log()->selectRaw('DATE(clicked_at) as date, COUNT(*) as n')->groupBy('date')->pluck('n', 'date');
        $periodClicks = (int) $perDay->sum();
        $viewsChartLabels = [];
        $viewsChartData = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $viewsChartLabels[] = now()->subDays($i)->translatedFormat('j M');
            $viewsChartData[] = (int) ($perDay[now()->subDays($i)->format('Y-m-d')] ?? 0);
        }
        // reorder(): the relation sorts by position, which would win over click_count.
        $topLinks = $bioPage->links()
            ->reorder()
            ->where('is_active', true)
            ->whereNotIn('type', BioLink::INERT_TYPES)
            ->orderByDesc('click_count')
            ->limit(10)
            ->get();
        $topCountries = $log()->whereNotNull('country')
            ->selectRaw('country, COUNT(*) as clicks')->groupBy('country')->orderByDesc('clicks')->limit(10)->get();
        $devicesData = $log()->whereNotNull('device')
            ->selectRaw('device, COUNT(*) as count')->groupBy('device')->orderByDesc('count')->get();
        $deviceChartLabels = $devicesData->pluck('device')->map(function ($device) {
            return self::deviceName($device);
        })->toArray();
        $deviceChartData = $devicesData->pluck('count')->toArray();
        $sourceLabels = ['qr' => __('QR code'), 'nfc' => __('NFC tag'), 'pwa' => __('Home-screen app')];
        $sources = $log()->selectRaw('source, COUNT(*) as n')->groupBy('source')->orderByDesc('n')->get()
            ->map(fn ($r) => ['label' => $sourceLabels[$r->source] ?? __('Link in bio'), 'value' => (int) $r->n])->values();
        // where the visitor came from, by site (the browser tells us only the address of the previous page)
        $ownHost = preg_replace('/^www\./', '', strtolower((string) parse_url(public_url(''), PHP_URL_HOST)));
        $sites = [];
        foreach ($log()->selectRaw('referrer, COUNT(*) as n')->groupBy('referrer')->toBase()->cursor() as $row) {
            $host = preg_replace('/^(www|m|l|lm)\./', '', strtolower((string) parse_url((string) $row->referrer, PHP_URL_HOST)));
            $label = $host === '' || $host === $ownHost ? __('Direct or unknown') : $host;
            $sites[$label] = ($sites[$label] ?? 0) + (int) $row->n;
        }
        $referrers = collect($sites)->sortDesc()->map(fn ($n, $host) => ['label' => (string) $host, 'value' => $n])->values();
        $recentClicks = BioClick::query()
            ->with('bioLink')
            ->whereIn('bio_link_id', $links)
            ->orderByDesc('clicked_at')
            ->limit(20)
            ->get();
        $totalClicks = $bioPage->getTotalClicks();
        $ctr = $bioPage->view_count > 0 ? round(($totalClicks / $bioPage->view_count) * 100, 2) : 0;
        $stats = [
            'totalViews' => $bioPage->view_count,
            'totalClicks' => $totalClicks,
            'periodClicks' => $periodClicks,
            'ctr' => $ctr,
            'activeLinks' => $bioPage->links()->where('is_active', true)->whereNotIn('type', BioLink::INERT_TYPES)->count(),
            'viewsChart' => [
                'labels' => $viewsChartLabels,
                'data' => $viewsChartData,
            ],
            'deviceChart' => [
                'labels' => $deviceChartLabels,
                'data' => $deviceChartData,
            ],
            'topLinks' => $topLinks,
            'topCountries' => $topCountries,
            'recentClicks' => $recentClicks,
            'sources' => $sources,
            'referrers' => $referrers,
        ];

        return view('bio::analytics', compact('bioPage', 'stats', 'days'));
    }

    /** What the analytics call a kind of device. */
    public static function deviceName(?string $device): string
    {
        return match (strtolower((string) $device)) {
            'mobile', 'phone' => __('Phone'),
            'tablet' => __('Tablet'),
            'desktop' => __('Computer'),
            'bot' => __('Bot'),
            default => __('Unknown'),
        };
    }

    /** "Kopi Senja (copy)" in the member's language: visitors of the copy read it too. A long name is cut, not the mark. */
    private static function copyTitle(string $title): string
    {
        return __(':title (copy)', ['title' => rtrim(mb_substr($title, 0, BioPage::TITLE_MAX - mb_strlen(__(':title (copy)', ['title' => '']))))]);
    }

    public function duplicate(BioPage $bioPage)
    {
        $this->authorize('view', $bioPage);
        // A page disabled by moderation can't be copied: the copy would have a new id, free of the lock, and could be
        // published again at once.
        if (AbuseFlag::locks('bio_page', $bioPage->id)) {
            abort(403, __('This page was disabled by moderation, so it cannot be copied. Contact support if you think this is a mistake.'));
        }
        if (auth()->user()->bioPages()->count() >= BioLimits::maxPages()) {
            return back()->withErrors(['slug' => __('You have reached the maximum limit of :max bio pages.', ['max' => BioLimits::maxPages()])]);
        }
        // The whole copy or nothing. Two copies made at the same moment can pick the same address: the later one tries again.
        $newBioPage = retry(3, fn () => DB::transaction(function () use ($bioPage) {
            // The base is trimmed so the suffix always fits in 20 characters; cutting the suffix instead repeated the same
            // address forever for long ones. A short base gets a longer number, so the copy meets the minimum length too.
            $counter = 1;
            $min = BioLimits::slugMin(auth()->user());
            do {
                $suffix = 'copy'.($counter > 1 ? $counter : '');
                $newSlug = substr($bioPage->slug, 0, 20 - strlen($suffix)).$suffix;
                if (strlen($newSlug) < $min) {
                    $base = $bioPage->slug.'copy';
                    $newSlug = $base.str_pad((string) $counter, $min - strlen($base), '0', STR_PAD_LEFT);
                }
                $counter++;
            } while (BioPage::where('slug', $newSlug)->exists() || SlugHold::until($newSlug, auth()->id()));
            $newBioPage = $bioPage->replicate(['view_count']);
            $newBioPage->slug = $newSlug;
            $newBioPage->title = self::copyTitle($bioPage->title);
            if ($newBioPage->badge === 'verified' && ! auth()->user()->isAdmin()) {
                $newBioPage->badge = null; // an admin gives the check to one page, not to its copies
            }
            $newBioPage->allow_indexing = false; // a copy is a new page: indexing is opt-in, and two pages with one text should not both be offered
            $newBioPage->save();
            // The copy is under the same decisions of a moderator as the original: its mark, and its blocks that are switched off.
            Moderation::inherit('bio_page', $bioPage->id, $newBioPage);
            foreach ($bioPage->links as $link) {
                $newLink = $link->replicate(['click_count', 'public_id']);
                $newLink->bio_page_id = $newBioPage->id;
                $newLink->save();
                Moderation::inherit('bio_link', $link->id, $newLink);
            }

            return $newBioPage;
        }), 0, fn ($e) => $e instanceof UniqueConstraintViolationException);

        return redirect()->route('bio.edit', $newBioPage)->with('success', __('The page has been copied.'))->with('bio_indexing_notice', true);
    }

    /**
     * Upload image for bio page blocks
     */
    public function uploadImage(Request $request, BioPage $bioPage)
    {
        $this->authorize('update', $bioPage);
        $request->validate(['image' => 'required|image|max:'.UploadLimits::kb('image')], UploadLimits::messages('image', 'image'));
        try {
            $favicon = $request->input('format') === 'png';
            $path = UploadLedger::add($bioPage->user_id, ImageOptimizer::store($request->file('image'), 'bio-images', $favicon ? 128 : null, 'image', $favicon ? 'png' : 'webp'), 'image');

            return response()->json([
                'success' => true,
                'path' => $path,
                'url' => '/storage/'.$path,
                'image_url' => '/storage/'.$path,
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => __('Failed to upload image: :reason', ['reason' => $e->getMessage()]),
            ], 500);
        }
    }

    /** Audio clips (mp3, m4a, ogg, wav) and PDF files (sizes: UploadLimits) for the audio and pdf blocks. */
    public function uploadMedia(Request $request, BioPage $bioPage)
    {
        $this->authorize('update', $bioPage);
        $request->validate(['file' => ['required', 'file', 'max:'.UploadLimits::kb('pdf'), 'mimetypes:audio/mpeg,audio/mp4,audio/x-m4a,audio/ogg,audio/wav,audio/x-wav,application/pdf']], UploadLimits::messages('file', 'pdf'));
        $file = $request->file('file');
        $isPdf = $file->getMimeType() === 'application/pdf';
        if (! $isPdf && $file->getSize() > UploadLimits::kb('audio') * 1024) {
            throw ValidationException::withMessages(['file' => UploadLimits::message('audio')]);
        }
        $ext = $isPdf ? 'pdf' : (['audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/ogg' => 'ogg', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav'][$file->getMimeType()] ?? 'mp3');
        $path = ($isPdf ? 'bio-files/' : 'bio-audio/').Str::random(40).'.'.$ext;
        Storage::disk('public')->putFileAs(dirname($path), $file, basename($path));
        UploadLedger::add($bioPage->user_id, $path, 'file');

        return response()->json(['success' => true, 'path' => $path, 'url' => '/storage/'.$path, 'kind' => $isPdf ? 'pdf' : 'audio', 'size' => $file->getSize()]);
    }

    /**
     * Upload avatar for bio page
     */
    public function uploadAvatar(Request $request, BioPage $bioPage)
    {
        $this->authorize('update', $bioPage);
        $request->validate(['avatar' => 'required|image|max:'.UploadLimits::kb('avatar')], UploadLimits::messages('avatar', 'avatar'));
        try {
            $oldAvatar = $bioPage->avatar_url;
            $path = UploadLedger::add($bioPage->user_id, ImageOptimizer::store($request->file('avatar'), 'avatars', null, 'avatar'), 'avatar');
            $bioPage->update(['avatar_url' => $path]);
            EditorTab::wrote($request, $bioPage);
            BioUploads::deleteIfUnused($oldAvatar);

            return response()->json([
                'success' => true,
                'avatar_url' => $path, // Return just the path
                'full_url' => '/storage/'.$path,
                'page_updated_at' => $bioPage->updated_at->toJSON(),
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => __('Failed to upload image: :reason', ['reason' => $e->getMessage()]),
            ], 500);
        }
    }

    /**
     * Upload thumbnail for bio link block
     */
    public function uploadThumbnail(Request $request, BioPage $bioPage)
    {
        $this->authorize('update', $bioPage);
        try {
            $path = UploadLedger::add($bioPage->user_id, $this->storeImageOrSvg($request, 'thumbnail', 'bio-thumbnails'), 'thumbnail');

            return response()->json([
                'success' => true,
                'thumbnail_url' => '/storage/'.$path,
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => __('Failed to upload image: :reason', ['reason' => $e->getMessage()]),
            ], 500);
        }
    }

    /**
     * Stores an uploaded icon, logo or thumbnail. PNG, JPG, GIF and WebP as before, and now SVG too: Laravel's `image`
     * rule refuses SVG (it can carry script), which is why SVG icons always failed. An SVG is rebuilt by SvgSanitizer
     * and stored as plain markup; anything it cannot make safe is refused with a message the editor shows.
     */
    private function storeImageOrSvg(Request $request, string $field, string $directory): string
    {
        $file = $request->file($field);
        if ($file && $file->isValid() && (strtolower($file->getClientOriginalExtension()) === 'svg' || $file->getClientMimeType() === 'image/svg+xml')) {
            $svg = $file->getSize() <= SvgSanitizer::MAX_BYTES ? SvgSanitizer::clean((string) file_get_contents($file->getRealPath())) : null;
            if ($svg === null) {
                throw ValidationException::withMessages([$field => __('This SVG cannot be used. Use a plain SVG without scripts or external files, up to 1 MB.')]);
            }
            $path = $directory.'/'.Str::random(40).'.svg';
            Storage::disk('public')->put($path, $svg);

            return $path;
        }
        $kind = ['avatars' => 'avatar', 'bio-thumbnails' => 'thumbnail', 'bio-icons' => 'icon', 'qr-logos' => 'logo'][$directory];
        $request->validate([$field => 'required|image|max:'.UploadLimits::kb($kind)], UploadLimits::messages($field, $kind));

        // the QR logo keeps its format and size for the QR generator; everything else is shrunk (WebP, right size)
        if ($directory === 'qr-logos') {
            ImageOptimizer::assertFits(@getimagesize($request->file($field)->getRealPath()), $field);

            return ImageOptimizer::storeAsSent($request->file($field), $directory) ?? ImageOptimizer::store($request->file($field), $directory, null, $field);
        }

        return ImageOptimizer::store($request->file($field), $directory, null, $field);
    }

    /**
     * Upload custom icon for bio link block
     */
    public function uploadIcon(Request $request, BioPage $bioPage)
    {
        $this->authorize('update', $bioPage);
        try {
            $path = UploadLedger::add($bioPage->user_id, $this->storeImageOrSvg($request, 'icon', 'bio-icons'), 'icon');

            return response()->json([
                'success' => true,
                'icon_url' => '/storage/'.$path,
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => __('Failed to upload image: :reason', ['reason' => $e->getMessage()]),
            ], 500);
        }
    }

    /**
     * Upload QR code logo
     */
    public function uploadQrLogo(Request $request, BioPage $bioPage)
    {
        $this->authorize('update', $bioPage);
        try {
            $oldLogo = $bioPage->qr_settings['logo_url'] ?? null;
            $path = UploadLedger::add($bioPage->user_id, $this->storeImageOrSvg($request, 'logo', 'qr-logos'), 'logo');
            $qrSettings = $bioPage->qr_settings ?? [];
            $qrSettings['logo_url'] = '/storage/'.$path;
            $bioPage->update(['qr_settings' => $qrSettings]);
            EditorTab::wrote($request, $bioPage);
            BioUploads::deleteIfUnused($oldLogo);

            return response()->json([
                'success' => true,
                'logo_url' => '/storage/'.$path,
                'page_updated_at' => $bioPage->updated_at->toJSON(), // the editor's next save starts from this version
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => __('Failed to upload image: :reason', ['reason' => $e->getMessage()]),
            ], 500);
        }
    }

    /**
     * Preview bio page (for iframe in editor)
     */
    public function preview(BioPage $bioPage)
    {
        $this->authorize('view', $bioPage);
        $bioPage->load(['links' => function ($query) {
            $query->orderBy('order')->orderBy('id');
        }]);

        return view('bio::editor.preview', compact('bioPage'));
    }
}
