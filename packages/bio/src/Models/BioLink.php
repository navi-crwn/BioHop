<?php

namespace Hop\Bio\Models;

use App\Models\User;
use App\Support\Moderation;
use Carbon\CarbonInterface;
use Hop\Bio\Contracts\UrlSafety;
use Hop\Bio\Support\ColumnDefaults;
use Hop\Bio\Support\EdgeCache;
use Hop\Bio\Support\FeedReader;
use Hop\Bio\Support\PayBlock;
use Hop\Bio\Support\ZoneName;
use Hop\Safety\DeepLink;
use Hop\Safety\DeepLinks;
use Hop\Safety\SafeContent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class BioLink extends Model
{
    use HasFactory;

    protected $fillable = [
        'bio_page_id',
        'type',
        'title',
        'url',
        'content',
        'description',
        'icon',
        'thumbnail_url',
        'brand',
        'btn_bg_color',
        'btn_text_color',
        'btn_border_color',
        'btn_icon_invert',
        'custom_icon',
        'settings',
        'is_active',
        'archived_at',
        'publish_at',
        'expire_at',
        'order',
        'click_count',
        // Advanced block fields
        'embed_url',
        'countdown_date',
        'countdown_label',
        'map_address',
        'map_zoom',
        'vcard_name',
        'vcard_phone',
        'vcard_email',
        'vcard_company',
        'faq_items',
        'html_content',
        'entrance_animation',
        'attention_animation',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'archived_at' => 'datetime',
        'publish_at' => 'datetime',
        'expire_at' => 'datetime',
        'btn_icon_invert' => 'boolean',
        'order' => 'integer',
        'click_count' => 'integer',
        'settings' => 'array',
        'faq_items' => 'array',
        'countdown_date' => 'datetime',
        'map_zoom' => 'integer',
    ];

    /** The columns that never hold null, with the defaults of the database (a switch that is emptied is off). */
    public const DEFAULTS = ['type' => 'link', 'map_zoom' => 15, 'order' => 0, 'is_active' => false, 'btn_icon_invert' => false];

    protected static function booted(): void
    {
        static::saving(fn (BioLink $link) => ColumnDefaults::fill($link, self::DEFAULTS));
        // Unguessable id for public click URLs (never expose the sequential id).
        static::creating(fn (BioLink $link) => $link->public_id ??= Str::random(12));
        // What a moderator switched off stays off, whichever way the save came (editor, Manage page, version, import, copy).
        static::saving(function (BioLink $link) {
            if ($link->is_active && ! Moderation::isActing() && (! $link->exists || $link->isDirty(['is_active', ...self::ADDRESS_COLUMNS]))
                && Moderation::refusal($link) !== null) {
                $link->is_active = false;
            }
        });
        // A block that appears, changes (not its click counter) or goes purges its page at the edge.
        static::saved(function (BioLink $link) {
            if ($link->wasRecentlyCreated || Arr::except($link->getChanges(), ['click_count']) !== []) {
                EdgeCache::purgePageId((int) $link->bio_page_id);
            }
        });
        static::deleted(fn (BioLink $link) => EdgeCache::purgePageId((int) $link->bio_page_id));
    }

    public function bioPage(): BelongsTo
    {
        return $this->belongsTo(BioPage::class);
    }

    /** The columns that can hold an address a visitor is sent to. */
    public const ADDRESS_COLUMNS = ['url', 'embed_url', 'settings', 'content', 'html_content'];

    /**
     * Every address this block can send a visitor to, by the field that holds it. The checks on save, abuse:scan and
     * App\Support\Moderation all read this list: a new kind of address belongs here and nowhere else.
     *
     * @return array<string, string>
     */
    public function destinations(): array
    {
        return self::destinationsOf($this->only(['type', ...self::ADDRESS_COLUMNS]));
    }

    /**
     * The same for a block that is not a model: a request on its way in, or a block inside a saved version.
     *
     * @return array<string, string>
     */
    public static function destinationsOf(array $block): array
    {
        $settings = is_array($block['settings'] ?? null) ? $block['settings'] : [];
        $out = ['url' => $block['url'] ?? null, 'embed_url' => $block['embed_url'] ?? null];
        foreach (['ios', 'android', 'web'] as $key) {
            $out["settings.{$key}"] = $settings[$key] ?? null;
        }
        foreach (['rules', 'variants'] as $list) {
            foreach (is_array($settings[$list] ?? null) ? $settings[$list] : [] as $i => $row) {
                $out["settings.{$list}.{$i}.url"] = is_array($row) ? ($row['url'] ?? null) : null;
            }
        }
        // Links written inside a text or HTML block, as the page prints them. A code block shows its content as plain text.
        foreach (($block['type'] ?? null) === 'code' ? [] : ['content', 'html_content'] as $field) {
            $html = is_string($block[$field] ?? null) ? $block[$field] : '';
            // the page decodes a text block before it prints it, so a link typed as &lt;a href…&gt; is a link too
            $html = $field === 'content' ? html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $html;
            if (stripos($html, 'href') !== false && preg_match_all('/\shref="([^"]*)"/i', SafeContent::html($html), $m)) {
                foreach (array_values(array_unique($m[1])) as $i => $href) {
                    $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5);
                    $out["{$field}.link{$i}"] = str_starts_with($href, '//') ? 'https:'.$href : $href;
                }
            }
        }

        // an uploaded file (/storage/…) is not an address elsewhere
        return array_filter(array_map(fn ($url) => is_scalar($url) ? trim((string) $url) : '', $out), fn ($url) => $url !== '' && ! SafeContent::isSitePath($url));
    }

    public function leads(): HasMany
    {
        return $this->hasMany(BioLead::class);
    }

    /** What a form block asks for: name, e-mail and phone, each on or off (name and e-mail by default). */
    public function formFields(): array
    {
        $s = $this->settings ?? [];
        $fields = [
            'name' => (bool) ($s['ask_name'] ?? true),
            'email' => (bool) ($s['ask_email'] ?? true),
            'phone' => (bool) ($s['ask_phone'] ?? false),
        ];

        return array_filter($fields) ?: ['email' => true];
    }

    /** @return array<int, array{title:string, url:string, date:?string}> the latest items of a feed block (cached an hour) */
    public function feedItems(bool $refresh = false): array
    {
        $url = trim((string) $this->url);
        if ($this->type !== 'rss' || ! preg_match('#^https?://#i', $url)) {
            return [];
        }

        return FeedReader::items($url, (int) ($this->settings['count'] ?? 5), $refresh);
    }

    /** @return array<int, string> the poll's options (2–6), empty when the poll is not ready */
    public function pollOptions(): array
    {
        $out = [];
        foreach ((array) ($this->settings['options'] ?? []) as $o) {
            $text = is_array($o) ? trim((string) ($o['text'] ?? '')) : '';
            if ($text !== '') {
                $out[] = mb_substr($text, 0, 80);
            }
        }

        return count($out) >= 2 ? array_slice($out, 0, 6) : [];
    }

    public function pollVotes(): HasMany
    {
        return $this->hasMany(BioPollVote::class);
    }

    /**
     * @param  string|list<string>|null  $voterHash  see BioPollVote::voterHashes()
     * @return array{counts:array<int,int>, total:int, voted:?int} votes per option and what this visitor chose (null: not voted)
     */
    public function pollResults(string|array|null $voterHash = null): array
    {
        $options = $this->pollOptions();
        $counts = array_fill(0, count($options), 0);
        foreach ($this->pollVotes()->selectRaw('option_index, count(*) as n')->groupBy('option_index')->pluck('n', 'option_index') as $i => $n) {
            if (isset($counts[$i])) {
                $counts[$i] = (int) $n;
            }
        }
        $voted = $voterHash ? $this->pollVotes()->whereIn('voter_hash', (array) $voterHash)->value('option_index') : null;

        return ['counts' => $counts, 'total' => array_sum($counts), 'voted' => $voted === null ? null : (int) $voted];
    }

    public function leadRetentionDays(): int
    {
        return max(1, min(365, (int) ($this->settings['retention_days'] ?? 90)));
    }

    public function clicks(): HasMany
    {
        return $this->hasMany(BioClick::class);
    }

    /** Shown on the page: switched on and not archived. */
    /** Shown on the page: switched on, not archived, and inside its schedule window (if any). */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)->whereNull('archived_at')
            ->where(fn ($q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('expire_at')->orWhere('expire_at', '>', now()));
    }

    /** Inside the schedule window: not before publish_at and not after expire_at. */
    public function isLive(): bool
    {
        return (! $this->publish_at || $this->publish_at->lte(now())) && (! $this->expire_at || $this->expire_at->gt(now()));
    }

    /** "scheduled" before publish_at, "expired" after expire_at, null when live. */
    public function scheduleState(): ?string
    {
        if ($this->publish_at && $this->publish_at->gt(now())) {
            return 'scheduled';
        }

        return $this->expire_at && $this->expire_at->lte(now()) ? 'expired' : null;
    }

    /** Block types that can no longer be made or shown. Old rows stay in the table; the public page skips them and the owner can delete them. */
    public const RETIRED_TYPES = ['whatsapp'];

    /** @return array<int, array{country:array<int,string>, device:string, os:string, from:?int, to:?int, url:string}> */
    public function routingRules(): array
    {
        $out = [];
        foreach ((array) ($this->settings['rules'] ?? []) as $r) {
            $url = is_array($r) ? trim((string) ($r['url'] ?? '')) : '';
            if (! preg_match('#^https?://#i', $url)) {
                continue;
            }
            $countries = array_values(array_filter(array_map(fn ($c) => strtoupper(trim($c)), explode(',', (string) ($r['country'] ?? ''))), fn ($c) => preg_match('/^[A-Z]{2}$/', $c)));
            $from = isset($r['from']) && $r['from'] !== '' && $r['from'] !== null ? (int) $r['from'] : null;
            $to = isset($r['to']) && $r['to'] !== '' && $r['to'] !== null ? (int) $r['to'] : null;
            $out[] = [
                'country' => $countries,
                'device' => in_array($r['device'] ?? 'any', ['mobile', 'tablet', 'desktop'], true) ? $r['device'] : 'any',
                'os' => in_array($r['os'] ?? 'any', ['ios', 'android'], true) ? $r['os'] : 'any',
                'from' => $from !== null && $to !== null ? $from : null,
                'to' => $from !== null && $to !== null ? $to : null,
                'url' => $url,
            ];
        }

        return $out;
    }

    /**
     * The zone the hours in the rules are read in: the one stored with the link. Rules from before it was stored keep
     * running in the zone they always ran in (the account's, which nothing ever set, so UTC).
     */
    public function rulesTimezone(?User $owner = null): string
    {
        foreach ([$this->settings['rules_timezone'] ?? null, $owner?->timezone] as $zone) {
            $zone = ZoneName::today($zone);
            if (is_string($zone) && in_array($zone, timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC), true)) {
                return $zone;
            }
        }

        return (string) config('app.timezone');
    }

    /**
     * The first rule whose conditions all hold decides the address: a rule with a country list needs the visitor's country,
     * one with hours needs the time in the owner's zone, the others need only the device or system. Null when none matches.
     *
     * @param  array{device?:string, os?:string}  $ua
     * @param  callable():?string  $country  looked up only when a rule asks for it
     */
    public function routedUrl(array $ua, callable $country, CarbonInterface $now): ?string
    {
        $device = strtolower((string) ($ua['device'] ?? ''));
        $os = strtolower((string) ($ua['os'] ?? ''));
        $isIos = (bool) preg_match('/ios|ipados/', $os);
        $isAndroid = str_contains($os, 'android');
        $code = null;
        $looked = false;
        foreach ($this->routingRules() as $rule) {
            if ($rule['device'] !== 'any' && $rule['device'] !== $device) {
                continue;
            }
            if (($rule['os'] === 'ios' && ! $isIos) || ($rule['os'] === 'android' && ! $isAndroid)) {
                continue;
            }
            if ($rule['from'] !== null) {
                $h = (int) $now->format('G');
                $inside = $rule['from'] <= $rule['to'] ? ($h >= $rule['from'] && $h < $rule['to']) : ($h >= $rule['from'] || $h < $rule['to']);
                if (! $inside) {
                    continue;
                }
            }
            if ($rule['country'] !== []) {
                if (! $looked) {
                    $code = $country();
                    $looked = true;
                }
                if (! $code || ! in_array(strtoupper($code), $rule['country'], true)) {
                    continue;
                }
            }

            return $rule['url'];
        }

        return null;
    }

    /** The app block's address for a visitor's operating system: iOS → App Store, Android → Play, else the web address. */
    public function appTarget(string $os): ?string
    {
        $s = $this->settings ?? [];
        $pick = preg_match('/ios|ipados/i', $os) ? ($s['ios'] ?? null) : (preg_match('/android/i', $os) ? ($s['android'] ?? null) : null);
        // The first one that is an address: an empty field never hides one that is filled in.
        foreach ([$pick, $s['web'] ?? null, $this->url, $s['ios'] ?? null, $s['android'] ?? null] as $url) {
            $url = is_string($url) ? trim($url) : '';
            if (preg_match('#^https?://#i', $url)) {
                return $url;
            }
        }

        return null;
    }

    /** Block types drawn as one big button. */
    public const BUTTON_TYPES = ['link', 'app'];

    /**
     * A button without an address: pressing it does nothing. The public page and the preview leave it out, and it cannot be
     * made any more (BioLinkController). A block stored that way before stays in the editor, where it can get its address.
     */
    public function isDeadButton(): bool
    {
        return match ($this->type) {
            'link' => SafeContent::url($this->url, UrlSafety::BIO_SCHEMES) === '#',
            'app' => $this->appTarget('') === null,
            default => false,
        };
    }

    /**
     * A text without words, a contact card without a single detail, a goal without a target: visitors would see an empty
     * box, so the public page and the preview leave it out until something is filled in.
     */
    public function isEmptyBlock(): bool
    {
        $has = fn ($value) => trim(str_replace("\u{a0}", ' ', html_entity_decode(strip_tags((string) $value, '<img>'), ENT_QUOTES | ENT_HTML5))) !== '';

        return match ($this->type) {
            'text' => ! $has($this->content),
            'vcard' => ! ($has($this->vcard_name) || $has($this->vcard_phone) || $has($this->vcard_email) || $has($this->vcard_company)),
            'goal' => (float) ($this->settings['target'] ?? 0) <= 0,
            default => false,
        };
    }

    /**
     * The app a block's web address belongs to (Hop\Safety\DeepLinks), for a phone to open instead of the page; null for
     * anything that is not an https address of a known app. The stored address stays the plain https one.
     */
    public function appDeepLink(): ?DeepLink
    {
        if ($this->type !== 'app') {
            return null;
        }
        $web = trim((string) (($this->settings['web'] ?? '') ?: $this->url));

        return preg_match('#^https://#i', $web) ? app(DeepLinks::class)->resolve($web) : null;
    }

    /** 0–100 for a goal block. */
    public function goalPercent(): int
    {
        $target = (float) ($this->settings['target'] ?? 0);
        $current = (float) ($this->settings['current'] ?? 0);

        return $target > 0 ? (int) max(0, min(100, round($current / $target * 100))) : 0;
    }

    /** @return array<int, array{url:string, caption:string}> */
    public function carouselImages(): array
    {
        $out = [];
        foreach ((array) ($this->settings['images'] ?? []) as $i) {
            $url = is_array($i) ? trim((string) ($i['url'] ?? '')) : '';
            if ($url !== '' && (preg_match('#^/?storage/bio-images/#', $url) || preg_match('#^https://#', $url))) {
                $out[] = ['url' => $url, 'caption' => trim((string) ($i['caption'] ?? ''))];
            }
        }

        return $out;
    }

    /**
     * A fingerprint of what the block holds, without the click count and the update time (a click moves both) and without
     * its place in the list, which is saved on its own.
     * A page that edits the block sends the one it was shown, and the block is refused when it no longer matches.
     */
    public function contentVersion(): string
    {
        // only the table's own content columns: a count added by withCount() or a loaded relation must not change it
        return sha1(json_encode(Arr::except(Arr::only($this->getAttributes(), array_merge(['id'], $this->getFillable())), ['click_count', 'order'])));
    }

    public function scopeNotArchived($query)
    {
        return $query->whereNull('archived_at');
    }

    public function scopeArchived($query)
    {
        return $query->whereNotNull('archived_at');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('order')->orderBy('id');
    }

    public function recordClick(array $data): BioClick
    {
        $click = $this->clicks()->create([
            'clicked_at' => now(),
            'country' => $data['country'] ?? null,
            // "portable media player" is longer than its column: the click was then not counted
            'device' => isset($data['device']) ? Str::limit($data['device'], 20, '') : null,
            'browser' => isset($data['browser']) ? Str::limit($data['browser'], 50, '') : null,
            // whole characters only: MariaDB refuses a cut one, and the click was then not counted
            'referrer' => isset($data['referrer']) ? Str::limit(mb_scrub((string) $data['referrer'], 'UTF-8'), 2000, '') : null,
            'source' => $data['source'] ?? null,
            'ip_address' => $data['ip_address'] ?? null,
        ]);
        $this->incrementClicks();

        return $click;
    }

    public function incrementClicks(): void
    {
        $this->increment('click_count');
    }

    /** Human name of each block type, for lists that show blocks outside the editor. */
    public const TYPE_NAMES = [
        'link' => 'Link', 'image' => 'Image', 'text' => 'Text', 'header' => 'Heading',
        'divider' => 'Divider', 'spacer' => 'Spacer', 'video' => 'Video', 'youtube' => 'YouTube',
        'music' => 'Music', 'spotify' => 'Spotify', 'soundcloud' => 'SoundCloud', 'vcard' => 'Contact card',
        'html' => 'HTML', 'countdown' => 'Countdown', 'map' => 'Map', 'faq' => 'FAQ', 'product' => 'Product', 'collection' => 'Collection', 'app' => 'App', 'form' => 'Form', 'rss' => 'Feed', 'poll' => 'Poll', 'goal' => 'Goal', 'audio' => 'Audio', 'carousel' => 'Carousel', 'pdf' => 'PDF', 'pay' => 'Payment',
        'email' => 'Email', 'code' => 'Code',
    ];

    /** Blocks a visitor can only read or use in place: they never get a click, so analytics leaves them out. */
    public const INERT_TYPES = ['text', 'header', 'divider', 'spacer', 'html', 'code', 'countdown', 'faq', 'collection', 'poll', 'form', 'rss', 'carousel', 'map', 'youtube', 'video', 'music', 'spotify', 'soundcloud', 'audio', 'pay'];

    public function typeName(): string
    {
        return __(self::TYPE_NAMES[$this->type] ?? Str::headline($this->type ?: 'block'));
    }

    /** The receive-payment block as the public page prints it (see Support\PayBlock); null when it holds nothing usable. */
    public function payView(): ?array
    {
        return $this->type === 'pay' && is_array($this->settings['pay'] ?? null) ? PayBlock::view($this->settings['pay']) : null;
    }

    /**
     * The FAQ rows worth showing: those with a question. Older rows may hold an empty question or a missing
     * answer; the public page and the summaries read this list, never faq_items directly.
     *
     * @return list<array{question:string, answer:string}>
     */
    public function faqItems(): array
    {
        return array_values(array_filter(array_map(fn ($it) => [
            'question' => trim((string) (is_array($it) ? ($it['question'] ?? '') : '')),
            'answer' => trim((string) (is_array($it) ? ($it['answer'] ?? '') : '')),
        ], is_array($this->faq_items) ? $this->faq_items : []), fn ($it) => $it['question'] !== ''));
    }

    /**
     * Main line for a block in admin lists. Many block types (text, divider, embeds, FAQ…)
     * have no title, so fall back to what the block actually holds.
     */
    public function displayTitle(): string
    {
        if (filled($this->title)) {
            return $this->title;
        }

        return match ($this->type) {
            'text' => $this->excerpt($this->content),
            'vcard' => $this->vcard_name,
            'countdown' => $this->countdown_label,
            'map' => $this->map_address,
            'faq' => $this->faqItems()[0]['question'] ?? null,
            'pay' => $this->payView()['payee'] ?? null,
            'html' => $this->excerpt($this->html_content),
            default => null,
        } ?: $this->typeName();
    }

    /** Second line: the destination or a short summary of the block's content. */
    public function displaySummary(): ?string
    {
        $detail = match ($this->type) {
            'link', 'email', 'image' => $this->url,
            'product' => trim($this->priceLabel().' · '.$this->url, ' ·'),
            'video', 'youtube', 'music', 'spotify', 'soundcloud' => $this->embed_url ?: $this->url,
            'text' => filled($this->title) ? $this->excerpt($this->content) : null,
            'vcard' => collect([$this->vcard_phone, $this->vcard_email, $this->vcard_company])->filter()->implode(' · '),
            'countdown' => $this->countdown_date?->format('j M Y, H:i'),
            'map' => filled($this->title) ? $this->map_address : null,
            'faq' => ($n = count($this->faqItems())) ? $n.' '.Str::plural('question', $n) : null,
            'code' => $this->content,
            'pay' => (($v = $this->payView()) ? trim($v['scheme'].' · '.$v['payee'], ' ·') : null),
            default => $this->url,
        };
        if ($this->type === 'link') {
            return $detail ?: null;
        }

        return collect([$this->typeName(), $detail ?: null])->filter()->implode(' · ');
    }

    /** Web address the summary line should link to, when the block points somewhere. */
    public function displaySummaryUrl(): ?string
    {
        $target = match ($this->type) {
            'video', 'youtube', 'music', 'spotify', 'soundcloud' => $this->embed_url ?: $this->url,
            'link', 'image', 'product' => $this->url,
            default => null,
        };

        return $target && preg_match('#^https?://#i', $target) ? $target : null;
    }

    /**
     * "Rp 120.000" / "$ 20" for a product block, from settings.price and settings.currency; empty when there is no price.
     * With variants at different prices it is "from <lowest>".
     */
    public function priceLabel(): string
    {
        $prices = array_values(array_filter(array_map(fn ($v) => $v['price'], $this->variants()), fn ($p) => $p !== null));
        $base = $this->settings['price'] ?? null;
        if ($base !== null && $base !== '') {
            $prices[] = (float) $base;
        }
        if ($prices === []) {
            return '';
        }
        $label = $this->formatPrice(min($prices));

        return count(array_unique($prices)) > 1 ? __('from :price', ['price' => $label]) : $label;
    }

    /** The struck-through "was" price, when settings.compare_price is above the price. */
    public function comparePriceLabel(): string
    {
        $was = $this->settings['compare_price'] ?? null;
        $price = $this->settings['price'] ?? null;
        if ($was === null || $was === '' || $price === null || $price === '' || (float) $was <= (float) $price) {
            return '';
        }

        return $this->formatPrice((float) $was);
    }

    /** Sold out when switched off by hand, when the stock count reached zero, or when every variant is out. */
    public function isSoldOut(): bool
    {
        if (! empty($this->settings['sold_out'])) {
            return true;
        }
        $stock = $this->settings['stock'] ?? null;
        if ($stock !== null && $stock !== '' && (int) $stock <= 0) {
            return true;
        }
        $variants = $this->variants();

        return $variants !== [] && ! array_filter($variants, fn ($v) => ! $v['sold_out']);
    }

    /** "Only 3 left" worth of stock: the count when it is tracked and between 1 and 5, else null. */
    public function lowStock(): ?int
    {
        $stock = $this->settings['stock'] ?? null;

        return $stock !== null && $stock !== '' && (int) $stock > 0 && (int) $stock <= 5 ? (int) $stock : null;
    }

    /** @return array<int, array{name:string, price:?float, stock:?int, url:?string, sold_out:bool}> */
    public function variants(): array
    {
        $out = [];
        foreach ((array) ($this->settings['variants'] ?? []) as $v) {
            if (! is_array($v) || trim((string) ($v['name'] ?? '')) === '') {
                continue;
            }
            $stock = isset($v['stock']) && $v['stock'] !== '' ? (int) $v['stock'] : null;
            $out[] = [
                'name' => trim((string) $v['name']),
                'price' => isset($v['price']) && $v['price'] !== '' ? (float) $v['price'] : null,
                'stock' => $stock,
                'url' => ! empty($v['url']) && preg_match('#^https?://#i', (string) $v['url']) ? (string) $v['url'] : null,
                'sold_out' => ! empty($v['sold_out']) || ($stock !== null && $stock <= 0),
            ];
        }

        return $out;
    }

    public function formatPrice(float $amount): string
    {
        return self::money($amount, (string) ($this->settings['currency'] ?? 'USD'));
    }

    /**
     * An amount with its currency, written the way people who pay in it read it: rupiah always as "Rp 65.000" (also
     * on an English page), other currencies in the page language ("$1,234.50", "1.234,50 €"). Whole numbers for
     * currencies without cents. App-local; it moves to the shared hop-ui money helper once that ships.
     */
    public static function money(float $amount, string $currency): string
    {
        $currency = strtoupper(trim($currency));
        $decimals = in_array($currency, ['IDR', 'JPY', 'KRW', 'VND'], true) ? 0 : 2;
        $locale = ['IDR' => 'id_ID'][$currency] ?? app()->getLocale();
        if (class_exists(\NumberFormatter::class)) {
            $fmt = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
            $fmt->setAttribute(\NumberFormatter::FRACTION_DIGITS, $decimals);
            $out = $fmt->formatCurrency($amount, $currency);
            if ($out !== false) {
                return str_replace("\u{00A0}", ' ', $out);
            }
        }
        if ($currency === 'IDR') {
            return 'Rp '.number_format($amount, 0, ',', '.');
        }

        return $currency.' '.number_format($amount, $decimals);
    }

    /** A plain number in the page language: "7,500,000" in English, "7.500.000" in Indonesian. */
    public static function number(float $amount): string
    {
        if (class_exists(\NumberFormatter::class)) {
            $out = (new \NumberFormatter(app()->getLocale(), \NumberFormatter::DECIMAL))->format($amount);
            if ($out !== false) {
                return str_replace("\u{00A0}", ' ', $out);
            }
        }

        return number_format($amount, floor($amount) == $amount ? 0 : 2);
    }

    /** Units of a goal bar that are money; the editor's preview uses the same list. Any other unit is a word ("pcs"). */
    public const GOAL_CURRENCIES = ['IDR', 'USD', 'EUR', 'GBP', 'SGD', 'MYR', 'JPY', 'AUD', 'INR', 'PHP', 'THB', 'VND', 'KRW', 'CNY', 'BRL', 'RUB', 'CAD', 'CHF'];

    /** The goal bar's amounts: money when the unit is a currency code (IDR, USD…), otherwise a number and its unit. */
    public function goalAmount(mixed $value): string
    {
        $unit = trim((string) ($this->settings['unit'] ?? ''));
        if (preg_match('/^[A-Za-z]{3}$/', $unit) && in_array(strtoupper($unit), self::GOAL_CURRENCIES, true)) {
            return self::money((float) $value, $unit);
        }

        return self::number((float) $value).($unit !== '' ? ' '.$unit : '');
    }

    private function excerpt(?string $html): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $text === '' ? null : Str::limit($text, 60);
    }
}
