<?php

namespace Hop\Bio\Models;

use App\Helpers\SocialUrlHelper;
use App\Models\AbuseFlag;
use App\Models\AbuseReport;
use App\Models\User;
use App\Support\Moderation;
use Hop\Bio\Contracts\UrlSafety;
use Hop\Bio\Support\ColumnDefaults;
use Hop\Bio\Support\EdgeCache;
use Hop\Bio\Support\SlugHold;
use Hop\Bio\Support\SocialLinksCast;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Arr;

class BioPage extends Model
{
    // One limit for the create form, the editor and the server (L3).
    public const TITLE_MAX = 45;

    public const BIO_MAX = 155;

    /** Social icons per page: the wizard, the editor, the server and the public page keep the same number. */
    public const SOCIAL_MAX = 5;

    use HasFactory;

    /** The address before the current save, so a renamed page leaves the edge cache under both. */
    public ?string $slugBeforeSave = null;

    /** Set before delete() when an administrator or the abuse scan removes the page: its address is closed to everybody. */
    public bool $removedByModeration = false;

    /** The columns that never hold null, with the defaults of the database (a switch that is emptied is off). */
    public const DEFAULTS = [
        'layout' => 'default', 'header_layout' => 'classic', 'background_type' => 'color', 'theme' => 'default', 'font_family' => 'default',
        'text_color' => '#000000', 'title_color' => '#000000', 'bio_color' => '#64748b', 'link_bg_color' => '#ffffff', 'link_text_color' => '#000000',
        'button_bg_color' => '#000000', 'button_text_color' => '#ffffff', 'button_shape' => 'rounded', 'button_shadow' => 'medium',
        'block_shape' => 'rounded', 'block_shadow' => 'sm', 'social_placement' => 'bottom', 'socials_position' => 'top', 'social_icons_position' => 'below_bio',
        'content_warning' => 'none', 'fab_type' => 'none', 'seo_noindex' => false, 'allow_indexing' => false, 'is_published' => false,
        'is_adult_content' => false, 'password_enabled' => false, 'is_public' => false, 'show_in_directory' => false, 'hide_branding' => false,
        'privacy_mode' => false, 'auto_utm' => false,
    ];

    /** Who may take an address of this page back: its owner, but nobody while a moderator has the page switched off. */
    private function slugHeldFor(): ?int
    {
        return AbuseFlag::locks('bio_page', $this->id) ? null : $this->user_id;
    }

    protected static function booted(): void
    {
        static::saving(fn (BioPage $page) => ColumnDefaults::fill($page, self::DEFAULTS));
        // What a moderator decided stands, whichever way the save came: the page stays unpublished, and its content
        // warning is never lower than the mark.
        static::saving(function (BioPage $page) {
            if (! $page->exists || Moderation::isActing()) {
                return;
            }
            if ($page->is_published && $page->isDirty('is_published') && AbuseFlag::locks('bio_page', $page->id)) {
                $page->is_published = false;
            }
            if ($page->isDirty(['content_warning', 'is_adult_content'])
                && Moderation::isLower($page->isAdult() ? self::WARNING_ADULT : $page->content_warning, $mark = Moderation::markLevel($page->id))) {
                $page->forceFill(['content_warning' => $mark, 'is_adult_content' => $mark === self::WARNING_ADULT]);
            }
        });
        static::updating(fn (BioPage $page) => $page->slugBeforeSave = $page->getOriginal('slug'));
        // Any change but the view counter (saved content, publish state, a touch after a block change) purges the copies
        // at the edge; a draft that stays a draft has none.
        static::saved(function (BioPage $page) {
            if ($page->wasRecentlyCreated || Arr::except($page->getChanges(), ['view_count']) === []
                || (! $page->is_published && ! $page->wasChanged('is_published'))) {
                return;
            }
            EdgeCache::purgeSlugs($page->slug, $page->slugBeforeSave ?? $page->slug);
        });
        static::saved(function (BioPage $page) {
            if ($page->wasRecentlyCreated || $page->wasChanged(['slug', 'user_id'])) {
                if ($page->slugBeforeSave !== null && $page->slugBeforeSave !== $page->slug) {
                    SlugHold::release($page->slugBeforeSave, $page->slugHeldFor());
                    AbuseReport::followPage($page->slugBeforeSave, $page->slug);
                }
                SlugHold::claim($page->slug, $page->user_id);
            }
        });
        static::deleted(function (BioPage $page) {
            EdgeCache::purgeSlugs($page->slug);
            SlugHold::release($page->slug, $page->removedByModeration ? null : $page->slugHeldFor());
        });
    }

    /** The four ways the top of a page can look; classic is the small centred avatar. */
    public const HEADER_LAYOUTS = ['classic', 'hero', 'banner', 'cutout'];

    /** The status chip text while it is current; null once status_until has passed. */
    public function statusLabel(): ?string
    {
        $text = trim((string) $this->status_text);
        if ($text === '' || ($this->status_until && $this->status_until->lte(now()))) {
            return null;
        }

        return $text;
    }

    public const FAB_TYPES = ['none', 'whatsapp', 'custom'];

    /** The floating button's address, or null when there is none to show. */
    public function fabHref(): ?string
    {
        $url = trim((string) $this->fab_url);
        if ($this->fab_type === 'whatsapp') {
            $digits = preg_replace('/\D+/', '', $url);

            return strlen($digits) >= 6 ? 'https://wa.me/'.$digits : null;
        }

        return $this->fab_type === 'custom' && preg_match('#^(https?://|mailto:|tel:)#i', $url) ? $url : null;
    }

    /**
     * Every address this page itself can send a visitor to (its blocks have their own list, BioLink::destinations()), by
     * the field that holds it. The checks on save, abuse:scan and App\Support\Moderation all read this list.
     *
     * @return array<string, string>
     */
    public function destinations(): array
    {
        $out = [];
        foreach ((array) $this->social_links as $i => $social) {
            // some platforms turn a bare "host.tld/path" handle into https://host.tld/path: the address the page links to counts
            $value = trim((string) (($social['value'] ?? '') ?: ($social['url'] ?? '')));
            $out["social_links.{$i}.value"] = $value === '' ? '' : SocialUrlHelper::buildUrl((string) ($social['platform'] ?? ''), $value);
        }
        $out += ['fab_url' => (string) $this->fabHref(), 'fallback_url' => trim((string) $this->fallback_url), 'footer_url' => trim((string) $this->footer_url)];

        return array_filter($out, fn ($url) => $url !== '' && app(UrlSafety::class)->scheme($url) !== null);
    }

    public function headerLayout(): string
    {
        return in_array($this->header_layout, self::HEADER_LAYOUTS, true) ? $this->header_layout : 'classic';
    }

    /** A new page is not offered to search engines until its owner turns indexing on; rows already stored keep their value. */
    protected $attributes = [
        'allow_indexing' => false,
    ];

    /** Whether the page may be offered to search engines at all: adult and sensitive pages never are. */
    public function indexingLocked(): bool
    {
        return (bool) $this->is_adult_content || ! in_array($this->content_warning ?: 'none', ['none'], true);
    }

    protected $fillable = [
        'user_id',
        'slug',
        'title',
        'bio',
        'status_text',
        'status_until',
        'avatar_url',
        'avatar_shape',
        'badge',
        'badge_color',
        'theme',
        'layout',
        'header_layout',
        'cover_image',
        'background_type',
        'background_value',
        'background_color',
        'background_gradient',
        'background_image',
        'text_color',
        'title_color',
        'bio_color',
        'link_bg_color',
        'link_text_color',
        'button_bg_color',
        'button_text_color',
        'button_shape',
        'button_shadow',
        'header_bg_color',
        'font_family',
        'block_shape',
        'block_shadow',
        'social_icon_color',
        'social_placement',
        'social_links',
        'socials',
        'socials_position',
        'social_icons_position',
        'seo_title',
        'seo_description',
        'og_image',
        'favicon',
        'seo_noindex',
        'custom_css',
        'is_published',
        'is_adult_content',
        'content_warning',
        'warning_reason',
        'password_enabled',
        'password',
        'is_public',
        'show_in_directory',
        'hide_branding',
        'auto_utm',
        'fallback_url',
        'footer_note',
        'footer_url',
        'privacy_mode',
        'webhook_url',
        'fab_type',
        'fab_label',
        'fab_url',
        'google_analytics_id',
        'facebook_pixel_id',
        'tiktok_pixel_id',
        'gtm_id',
        'view_count',
        'allow_indexing',
        'qr_settings',
        'hover_effect',
        'background_animation',
    ];

    protected $hidden = [
        'password',
        'webhook_secret',
    ];

    protected $casts = [
        'social_links' => SocialLinksCast::class,
        'socials' => 'array',
        'qr_settings' => 'array',
        'is_published' => 'boolean',
        'is_adult_content' => 'boolean',
        'password_enabled' => 'boolean',
        'is_public' => 'boolean',
        'show_in_directory' => 'boolean',
        'hide_branding' => 'boolean',
        'auto_utm' => 'boolean',
        'privacy_mode' => 'boolean',
        'status_until' => 'datetime',
        'webhook_secret' => 'encrypted',
        'seo_noindex' => 'boolean',
        'allow_indexing' => 'boolean',
        'view_count' => 'integer',
    ];

    public const WARNING_NONE = 'none';

    public const WARNING_SENSITIVE = 'sensitive';

    public const WARNING_ADULT = 'adult';

    public function getContentWarningAttribute(?string $val): string
    {
        if ($val && in_array($val, [self::WARNING_NONE, self::WARNING_SENSITIVE, self::WARNING_ADULT], true)) {
            return $val;
        }

        return $this->is_adult_content ? self::WARNING_ADULT : self::WARNING_NONE;
    }

    public function isAdult(): bool
    {
        return $this->content_warning === self::WARNING_ADULT || (bool) $this->is_adult_content;
    }

    public function isSensitive(): bool
    {
        return $this->content_warning === self::WARNING_SENSITIVE;
    }

    public function requiresContentWarning(): bool
    {
        return $this->isAdult() || $this->isSensitive();
    }

    public function getRouteKeyName()
    {
        return 'slug';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Route binding for /webhook/{delivery} looks for this name */
    public function deliveries(): HasMany
    {
        return $this->hasMany(BioWebhookDelivery::class);
    }

    public function webhookDeliveries(): HasMany
    {
        return $this->hasMany(BioWebhookDelivery::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(BioRevision::class);
    }

    public function links(): HasMany
    {
        // the id breaks a tie, so blocks with the same order read alike in the editor, the public page and the API
        return $this->hasMany(BioLink::class)->orderBy('order')->orderBy('id');
    }

    /**
     * Used by scoped route bindings ({bioPage}/links/{bioLink}).
     */
    public function bioLinks(): HasMany
    {
        return $this->hasMany(BioLink::class);
    }

    public function clicks(): HasManyThrough
    {
        return $this->hasManyThrough(BioClick::class, BioLink::class);
    }

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    /**
     * The page at an address a visitor asked for. MariaDB takes "kópi-senja" and "kopi-senja " for "kopi-senja" when it
     * compares; an address has only plain letters, so anything else is no page.
     */
    public function scopeBySlug($query, string $slug)
    {
        return preg_match('/^[\x21-\x7E]+$/D', $slug) ? $query->where('slug', $slug) : $query->whereRaw('1 = 0');
    }

    public function incrementViews(): void
    {
        // Traffic is not an editor change; preserve the optimistic-lock timestamp.
        static::withoutTimestamps(fn () => $this->increment('view_count'));
    }

    public function getTotalClicks(): int
    {
        return $this->links()->sum('click_count');
    }

    public function getTopLinks(int $limit = 5)
    {
        return $this->links()
            ->where('is_active', true)
            ->orderByDesc('click_count')
            ->limit($limit)
            ->get();
    }
}
