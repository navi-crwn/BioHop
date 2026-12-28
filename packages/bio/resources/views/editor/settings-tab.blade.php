<!-- Settings Tab Content: Search & sharing · Privacy · Tools · Versions as sub-tabs, one group of cards at a time. -->
<div x-data="settingsTab()" @settings-section.window="select($event.detail)">
    <nav class="be-design-nav mb-3" role="tablist" aria-label="{{ __('Settings sections') }}" @keydown.arrow-right.prevent="step(1)" @keydown.arrow-left.prevent="step(-1)">
        <template x-for="s in sections" :key="s[0]">
            <button type="button" role="tab" :id="'settings-tab-' + s[0]" :aria-selected="String(group === s[0])" :tabindex="group === s[0] ? 0 : -1" :class="{ 'is-active': group === s[0] }" @click="select(s[0])" x-text="label(s[0])"></button>
        </template>
    </nav>
<!-- Page address: its own button, never the autosave -->
<div data-settings-section="search" x-show="group === 'search'" x-cloak class="editor-card" x-data="{ slug: bioPage.slug, problem: '', busy: false,
    get changed() { return bioSlug.clean(this.slug) !== '' && bioSlug.clean(this.slug) !== bioPage.slug; },
    typed() { this.problem = this.changed ? bioSlug.problem(this.slug) : ''; },
    async check(value) { if (!this.changed || this.problem) return; const a = await bioSlug.check(value, bioPage.slug); if (a.available === false && value === this.slug) this.problem = a.message; },
    async save(event) { this.busy = true; this.problem = await renamePage(this.slug, event); if (!this.problem && !this.changed) this.slug = bioPage.slug; this.busy = false; } }">
    <div class="editor-card-header">
        <h3 class="editor-card-title">{{ __('Page address') }}</h3>
    </div>
    <div class="form-group">
        <label for="bfsettin-slug" class="form-label">{{ public_host() }}/b/</label>
        <div class="flex flex-wrap items-center gap-2">
            <input id="bfsettin-slug" type="text" x-model="slug" @input="typed()" @input.debounce.400ms="check($event.target.value)" @keydown.enter.prevent="changed && !problem && save($event)" class="form-input min-w-0 flex-1" maxlength="20" autocomplete="off" autocapitalize="none" spellcheck="false" data-lpignore="true" data-1p-ignore="true" :aria-invalid="String(problem !== '')" aria-describedby="bfsettin-slug-hint bfsettin-slug-problem">
            <button type="button" class="btn-soft btn-sm" :disabled="busy || !changed || problem !== ''" @click="save($event)">{{ __('Change address') }}</button>
        </div>
        <p id="bfsettin-slug-problem" class="be-field-error" aria-live="polite" x-show="problem" x-cloak x-text="problem"></p>
        <p id="bfsettin-slug-hint" class="text-xs editor-text-muted mt-1">{{ __('The old address stops working as soon as you change it.') }}</p>
    </div>
</div>
<!-- SEO Settings with Google Preview -->
<div data-settings-section="search" x-show="group === 'search'" x-cloak class="editor-card">
    <div class="editor-card-header">
        <h3 class="editor-card-title">{{ __('Search engines') }}</h3>
    </div>
    <div class="grid gap-4 xl:grid-cols-2 xl:items-start">
        <div class="space-y-4 min-w-0">
        <!-- Search engine indexing: off for a new page; adult and sensitive pages cannot switch it on -->
        <div class="flex items-center justify-between gap-4" data-indexing-switch>
            <div class="min-w-0">
                <p id="bfsettin-idx" class="font-medium text-slate-900 dark:text-white">{{ __('Search engine indexing') }}</p>
                <p id="bfsettin-idx-hint" class="text-sm editor-text-muted" x-show="!indexingLocked()">{{ __('Off for new pages. Turn it on to let Google and other search engines list this page.') }}</p>
                <p id="bfsettin-idx-why" class="text-sm editor-text-muted" x-show="indexingLocked()" x-cloak>{{ __('Pages with adult or sensitive content are not offered to search engines.') }}</p>
                <p class="text-xs editor-text-muted" x-show="!indexingLocked()">{{ __('A page with fewer than :blocks enabled blocks or a description under :chars characters stays out of search until it is filled in.', ['blocks' => \App\Support\BioIndexability::MIN_BLOCKS, 'chars' => \App\Support\BioIndexability::MIN_DESCRIPTION_CHARS]) }}</p>
                <p class="be-field-error" x-show="fieldErrors.allow_indexing" x-cloak x-text="fieldErrors.allow_indexing"></p>
            </div>
            <label class="toggle-switch shrink-0" x-show="!indexingLocked()">
                <input type="checkbox" x-model="bioPage.allow_indexing" aria-labelledby="bfsettin-idx" aria-describedby="bfsettin-idx-hint">
                <span class="toggle-slider"></span>
            </label>
            {{-- Locked: a switch that is off and cannot be changed, with the reason read out with it. --}}
            <label class="toggle-switch is-locked shrink-0" x-show="indexingLocked()" x-cloak>
                <input type="checkbox" disabled aria-labelledby="bfsettin-idx" aria-describedby="bfsettin-idx-why">
                <span class="toggle-slider"></span>
            </label>
        </div>
        <div class="form-group">
            <label for="bfsettin-1" class="form-label">{{ __('Page title') }}</label>
            <input id="bfsettin-1" type="text" x-model="bioPage.seo_title" class="form-input" placeholder="{{ __('Leave empty to use display name') }}" maxlength="60" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other">
            <div class="flex justify-between mt-1">
                <p class="text-xs editor-text-muted">{{ __('Shown in the browser tab and in search results, followed by “ | BioHop”') }}</p>
                <p class="text-xs" :class="(bioPage.seo_title || '').length > 52 ? 'text-orange-500' : 'editor-text-muted'" x-text="(bioPage.seo_title || '').length + '/60'"></p>
            </div>
            <p class="be-field-error" x-show="fieldErrors.seo_title" x-cloak x-text="fieldErrors.seo_title"></p>
        </div>
        <div class="form-group">
            <label for="bfsettin-2" class="form-label">{{ __('Description for search engines') }}</label>
            <textarea id="bfsettin-2" x-model="bioPage.seo_description" class="form-input form-textarea" placeholder="{{ __('One or two sentences about the page') }}" rows="2" maxlength="160" autocomplete="off" data-lpignore="true" data-1p-ignore="true"></textarea>
            <div class="flex justify-between mt-1">
                <p class="text-xs editor-text-muted">{{ __('120 to 160 characters work best') }}</p>
                <p class="text-xs" :class="(bioPage.seo_description || '').length > 150 ? 'text-orange-500' : 'editor-text-muted'" x-text="(bioPage.seo_description || '').length + '/160'"></p>
            </div>
            <p class="be-field-error" x-show="fieldErrors.seo_description" x-cloak x-text="fieldErrors.seo_description"></p>
        </div>
        </div>
        <!-- Google Preview -->
        <div class="min-w-0 bg-white border border-slate-200 rounded-lg p-4 dark:bg-slate-900 dark:border-(--editor-border)">
            <p class="text-xs editor-text-muted mb-3 uppercase tracking-wide font-medium">{{ __('Preview in Google') }}</p>
            <div class="space-y-1">
                <p class="text-sm text-blue-700 dark:text-blue-400 truncate" x-text="'{{ public_url('b') }}/' + bioPage.slug"></p>
                <h4 class="text-lg text-blue-800 dark:text-blue-300 font-medium truncate hover:underline cursor-pointer" 
                    x-text="(bioPage.seo_title || bioPage.title || $tr('Your page title')) + ' | BioHop'"></h4>
                <p class="text-sm text-slate-600 dark:text-slate-400 line-clamp-2" 
                   x-text="bioPage.seo_description || bioPage.bio || $tr('Your page description appears here, under the title, in search results.')"></p>
            </div>
        </div>
    </div>
</div>
<!-- Sharing: picture and favicon -->
<div data-settings-section="search" x-show="group === 'search'" x-cloak class="editor-card">
    <div class="editor-card-header">
        <h3 class="editor-card-title">{{ __('Sharing') }}</h3>
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="form-label">{{ __('Share picture (Open Graph)') }}</label>
            <p class="text-xs editor-text-muted mb-2">{{ __('Shown when the page is shared on WhatsApp, Telegram, X or Facebook. 1200×630 works best; without one the profile picture is used.') }}</p>
            <input aria-label="{{ __('Upload share picture') }}" type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/bmp" class="hidden" x-ref="ogInput" @change="uploadPageImage('og_image', $event)">
            <div class="flex items-center gap-2">
                <button type="button" @click="$refs.ogInput.click()" class="btn btn-secondary text-sm py-2 flex-1">{{ __('Upload picture') }}</button>
                @if (\Hop\Bio\Support\PixelHopMedia::enabled())
                <button type="button" x-show="pixelhopAvailable()" @click="openPixelHop('og')" class="btn btn-secondary text-sm py-2 flex-1">{{ __('Choose from PixelHop') }}</button>
                @endif
                <button type="button" x-show="bioPage.og_image" @click="bioPage.og_image = ''" class="btn btn-secondary text-sm py-2">{{ __('Remove') }}</button>
            </div>
            <template x-if="bioPage.og_image"><img :src="pageImageUrl(bioPage.og_image)" alt="{{ __('Share picture') }}" class="mt-2 w-full h-24 object-cover rounded-lg"></template>
        </div>
        <div>
            <label class="form-label">Favicon</label>
            <p class="text-xs editor-text-muted mb-2">{{ __('The small icon in the browser tab. A square PNG, 64×64 or larger.') }}</p>
            <input aria-label="{{ __('Upload favicon') }}" type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/bmp" class="hidden" x-ref="favInput" @change="uploadPageImage('favicon', $event)">
            <div class="flex items-center gap-2">
                <button type="button" @click="$refs.favInput.click()" class="btn btn-secondary text-sm py-2 flex-1">{{ __('Upload favicon') }}</button>
                @if (\Hop\Bio\Support\PixelHopMedia::enabled())
                <button type="button" x-show="pixelhopAvailable()" @click="openPixelHop('favicon')" class="btn btn-secondary text-sm py-2 flex-1">{{ __('Choose from PixelHop') }}</button>
                @endif
                <button type="button" x-show="bioPage.favicon" @click="bioPage.favicon = ''" class="btn btn-secondary text-sm py-2">{{ __('Remove') }}</button>
            </div>
            <template x-if="bioPage.favicon"><img :src="pageImageUrl(bioPage.favicon)" alt="Favicon" class="mt-2 w-10 h-10 rounded-md object-contain" style="background: var(--editor-input-bg)"></template>
        </div>
    </div>
</div>
<!-- {{ __('Privacy and visibility') }} -->
<div data-settings-section="privacy" x-show="group === 'privacy'" x-cloak class="editor-card">
    <div class="editor-card-header">
        <h3 class="editor-card-title">{{ __('Privacy and visibility') }}</h3>
    </div>
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <p class="font-medium text-slate-900 dark:text-white">{{ __('Public page') }}</p>
                <p class="text-sm editor-text-muted">{{ __('Anyone with the link can view your page') }}</p>
                <p x-show="moderation.page" x-cloak class="be-held" x-text="moderation.page"></p>
            </div>
            <label class="toggle-switch shrink-0" :class="{ 'is-locked': moderation.page }">
                <input type="checkbox" x-model="bioPage.is_published" :disabled="!!moderation.page && !bioPage.is_published" aria-label="{{ __('Public page') }}">
                <span class="toggle-slider"></span>
            </label>
        </div>
        <!-- Unlisted: not in search engines; the address still works -->
        <div class="flex items-center justify-between">
            <div>
                <p class="font-medium text-slate-900 dark:text-white">{{ __('Unlisted') }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">{{ __('Only people who have the address can find the page. Search engines do not index it.') }}</p>
            </div>
            <label class="toggle-switch">
                <input type="checkbox" :checked="!bioPage.allow_indexing" @change="bioPage.allow_indexing = !$event.target.checked && !indexingLocked()" aria-label="{{ __('Unlisted') }}">
                <span class="toggle-slider"></span>
            </label>
        </div>
        <!-- Privacy mode: no counting at all -->
        <div class="flex items-center justify-between">
            <div>
                <p class="font-medium text-slate-900 dark:text-white">{{ __('Privacy mode') }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">{{ __('Stops counting views and clicks for this page. Analytics stay as they are and stop growing.') }}</p>
            </div>
            <label class="toggle-switch">
                <input type="checkbox" x-model="bioPage.privacy_mode" aria-label="{{ __('Privacy mode') }}">
                <span class="toggle-slider"></span>
            </label>
        </div>
        <!-- Fallback address while unpublished -->
        <div x-show="!bioPage.is_published" x-transition>
            <label for="bfsettin-fb" class="form-label">{{ __('While unpublished, send visitors to') }}</label>
            <input id="bfsettin-fb" type="url" x-model="bioPage.fallback_url" class="form-input" placeholder="https://your-site.example" autocomplete="off">
            <p class="text-xs editor-text-muted mt-1">{{ __('Leave empty to show the usual “not found” page.') }}</p>
        </div>
        <!-- UTM on outgoing links -->
        <div class="flex items-center justify-between">
            <div>
                <p class="font-medium text-slate-900 dark:text-white">{{ __('Add UTM to outgoing links') }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">{!! __('Adds :tags to every http(s) link that has no UTM of its own, so clicks show up in the statistics of the site they lead to.', ['tags' => 'utm_source=biohop, utm_medium=bio, utm_campaign=<span x-text="bioPage.slug"></span>']) !!}</p>
            </div>
            <label class="toggle-switch">
                <input type="checkbox" x-model="bioPage.auto_utm" aria-label="{{ __('Add UTM parameters to outgoing links') }}">
                <span class="toggle-slider"></span>
            </label>
        </div>
        <!-- 18+ Adult Content & Warning Gate -->
        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <div>
                    <p class="font-medium text-slate-900 dark:text-white flex items-center gap-2">
                        <svg class="w-4 h-4 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        {{ __('Content warning') }}
                    </p>
                    <p class="text-sm editor-text-muted">{{ __('The creator has marked this page as containing sensitive material.') }}</p>
                    <p x-show="moderation.markText" x-cloak class="be-held" x-text="moderation.markText"></p>
                </div>
            </div>
            <div class="grid grid-cols-3 gap-2">
                <label class="flex items-center gap-2 p-2.5 rounded-lg border cursor-pointer text-xs font-medium"
                       :class="[(bioPage.content_warning || (bioPage.is_adult_content ? 'adult' : 'none')) === 'none' ? 'border-primary-500 bg-primary-50 dark:bg-primary-950/30' : 'border-(--editor-border)', moderation.mark !== 'none' ? 'opacity-50 cursor-not-allowed' : '']">
                    <input type="radio" name="content_warning" value="none" :disabled="moderation.mark !== 'none'" 
                           :checked="(bioPage.content_warning || (bioPage.is_adult_content ? 'adult' : 'none')) === 'none'"
                           @change="bioPage.content_warning = 'none'; bioPage.is_adult_content = false" class="sr-only">
                    <span>{{ __('None') }}</span>
                </label>
                <label class="flex items-center gap-2 p-2.5 rounded-lg border cursor-pointer text-xs font-medium"
                       :class="[(bioPage.content_warning || (bioPage.is_adult_content ? 'adult' : 'none')) === 'sensitive' ? 'border-amber-500 bg-amber-50 dark:bg-amber-950/30 text-amber-700 dark:text-amber-300' : 'border-(--editor-border)', moderation.mark === 'adult' ? 'opacity-50 cursor-not-allowed' : '']">
                    <input type="radio" name="content_warning" value="sensitive" :disabled="moderation.mark === 'adult'" 
                           :checked="(bioPage.content_warning || (bioPage.is_adult_content ? 'adult' : 'none')) === 'sensitive'"
                           @change="bioPage.content_warning = 'sensitive'; bioPage.is_adult_content = false" class="sr-only">
                    <span>{{ __('Sensitive content') }}</span>
                </label>
                <label class="flex items-center gap-2 p-2.5 rounded-lg border cursor-pointer text-xs font-medium"
                       :class="(bioPage.content_warning || (bioPage.is_adult_content ? 'adult' : 'none')) === 'adult' ? 'border-red-500 bg-red-50 dark:bg-red-950/30 text-red-700 dark:text-red-300' : 'border-(--editor-border)'">
                    <input type="radio" name="content_warning" value="adult" 
                           :checked="(bioPage.content_warning || (bioPage.is_adult_content ? 'adult' : 'none')) === 'adult'"
                           @change="bioPage.content_warning = 'adult'; bioPage.is_adult_content = true" class="sr-only">
                    <span>{{ __('Adult 18+') }}</span>
                </label>
            </div>
            <div x-show="(bioPage.content_warning || (bioPage.is_adult_content ? 'adult' : 'none')) !== 'none'" x-collapse>
                <label for="bio-warning-reason" class="form-label text-xs">{{ __('Reason (optional)') }}</label>
                <input id="bio-warning-reason" type="text" x-model="bioPage.warning_reason" class="form-input text-xs" maxlength="255">
            </div>
        </div>
        <!-- Password Protection -->
        <div class="border-t border-(--editor-border) pt-4">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <p class="font-medium text-slate-900 dark:text-white flex items-center gap-2">
                        <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>
                        {{ __('Password protection') }}
                    </p>
                    <p class="text-sm editor-text-muted">{{ __('Require a password to view this page') }}</p>
                </div>
                <label class="toggle-switch">
                    <input type="checkbox" aria-label="{{ __('Password protection') }}" x-model="bioPage.password_enabled" @change="if(!$event.target.checked) bioPage.password = ''">
                    <span class="toggle-slider"></span>
                </label>
            </div>
            <div x-show="bioPage.password_enabled" x-collapse>
                <div class="form-group mb-0">
                    <label for="bfsettin-3" class="form-label">{{ __('Password') }}</label>
                    <div class="relative">
                        <input id="bfsettin-3" :type="showPassword ? 'text' : 'password'" 
                               x-model="bioPage.password" 
                               class="form-input pr-10" 
                               placeholder="{{ __('Enter password for your page') }}"
                               maxlength="50"
                               autocomplete="new-password"
                               data-lpignore="true"
                               data-1p-ignore="true"
                               data-form-type="other">
                        <button :aria-label="showPassword ? $tr('Hide password') : $tr('Show password')" type="button" @click="showPassword = !showPassword" 
                                class="absolute right-3 top-1/2 -translate-y-1/2 editor-text-muted hover:editor-text">
                            <svg x-show="!showPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                            </svg>
                            <svg x-show="showPassword" x-cloak class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                            </svg>
                        </button>
                    </div>
                    <p class="text-xs editor-text-muted mt-1" x-show="!passwordMissing()">{{ __('Visitors must enter this password to access your page') }}</p>
                    <p class="text-xs text-amber-700 dark:text-amber-300 mt-1" role="status" x-show="passwordMissing()" x-cloak data-password-missing>{{ __('Not protected yet: type a password. Until then everybody can open the page.') }}</p>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- Analytics -->
<div data-settings-section="tools" x-show="group === 'tools'" x-cloak class="editor-card">
    <div class="editor-card-header">
        <h3 class="editor-card-title">{{ __('Analytics') }}</h3>
    </div>
    <div class="space-y-4">
        <div class="form-group">
            <label for="bfsettin-4" class="form-label">Google Analytics ID</label>
            <input id="bfsettin-4" type="text" x-model="bioPage.google_analytics_id" class="form-input" placeholder="G-XXXXXXXXXX" pattern="G-[A-Z0-9]+" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other" inputmode="text">
            <p class="text-xs editor-text-muted mt-1">{{ __('Starts with G-, for example G-ABC123DEF4') }}</p>
        </div>
        <div class="form-group">
            <label for="bfsettin-5" class="form-label">Facebook Pixel ID</label>
            <input id="bfsettin-5" type="text" x-model="bioPage.facebook_pixel_id" class="form-input" placeholder="123456789012345" pattern="\d{10,20}" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other" inputmode="numeric">
            <p class="text-xs editor-text-muted mt-1">{{ __('A number of 15 digits, for example 123456789012345') }}</p>
        </div>
        <div class="form-group">
            <label for="bfsettin-6" class="form-label">TikTok Pixel ID</label>
            <input id="bfsettin-6" type="text" x-model="bioPage.tiktok_pixel_id" class="form-input" placeholder="CXXXXXXXXXXXXXXXXXX" pattern="[A-Z0-9]{20,30}" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other" inputmode="text">
            <p class="text-xs editor-text-muted mt-1">{{ __('20 to 30 letters and digits, for example C123ABC456DEF789GHI') }}</p>
        </div>
        <div class="form-group">
            <label for="bfsettin-7" class="form-label">Google Tag Manager</label>
            <input id="bfsettin-7" type="text" x-model="bioPage.gtm_id" class="form-input" placeholder="GTM-XXXXXXX" pattern="GTM-[A-Z0-9]{4,12}" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other">
            <p class="text-xs editor-text-muted mt-1">{{ __('Like the pixels, it loads only after the visitor agrees in the consent banner.') }}</p>
        </div>
    </div>
</div>
<!-- Webhook -->
<div data-settings-section="tools" x-show="group === 'tools'" x-cloak class="editor-card" x-data="{ info: null, show: false, busy: false, msg: '',
        csrf() { return document.head.querySelector('meta[name=csrf-token]')?.content || ''; },
        async load() { try { const r = await fetch(bioEditorUrl('/webhook'), { headers: { 'Accept': 'application/json' } }); this.info = r.ok ? await r.json() : null; } catch (e) { this.info = null; } },
        when(iso) { return iso ? new Date(iso).toLocaleString([], { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : ''; },
        async post(path, okMsg) { this.busy = true; this.msg = ''; try { const r = await fetch(bioEditorUrl('/webhook' + path), { method: 'POST', headers: { 'X-CSRF-TOKEN': this.csrf(), 'Accept': 'application/json' } }); this.msg = r.ok ? okMsg : $tr('Save the address first (it must be https).'); } catch (e) { this.msg = $tr('Something went wrong'); } this.busy = false; await this.load(); } }"
     x-init="$watch('activeTab', t => { if (t === 'settings') load(); }); if (activeTab === 'settings') load();">
    <div class="editor-card-header">
        <h3 class="editor-card-title">{{ __('Webhook') }}</h3>
    </div>
    <p class="text-xs editor-text-muted mb-3">{{ __('Send each new entry of your sign-up forms to an address of yours (Zapier, Make, n8n, your own server) as soon as it arrives. It is signed so you can check it came from BioHop. Entries contain what visitors typed, so only send them to a service you trust.') }}</p>
    <div class="form-group">
        <label for="bfsettin-wh" class="form-label">{{ __('Address (https)') }}</label>
        <input id="bfsettin-wh" type="url" x-model="bioPage.webhook_url" class="form-input" placeholder="https://hooks.example.com/bio" autocomplete="off">
        <p class="text-xs editor-text-muted mt-1">{{ __('Save the page first, then send a test. Leave empty to turn it off.') }}</p>
    </div>
    <template x-if="info && info.url">
        <div class="mt-3 space-y-3">
            <div class="flex items-center gap-2">
                <input :type="show ? 'text' : 'password'" readonly class="form-input text-xs font-mono" :value="info.secret || ''" aria-label="{{ __('Signing secret') }}">
                <button type="button" class="btn btn-secondary text-xs py-1.5 px-2" @click="show = !show" x-text="show ? $tr('Hide') : $tr('Show')"></button>
                <button type="button" class="btn btn-secondary text-xs py-1.5 px-2" :disabled="busy" @click="hopDialog.confirm({ title: @js(__('Make a new secret?')), message: @js(__('The old one stops working at once. Update the receiving side with the new secret.')), ok: @js(__('New secret')), anchor: $el }).then(yes => { if (yes) post('/secret', $tr('New secret made.')) })">{{ __('New secret') }}</button>
            </div>
            <p class="text-xs editor-text-muted">{!! __('Check each request: :signature is :prefix and the HMAC-SHA256 of :body with this secret (the timestamp is in :timestamp; ignore requests older than five minutes).', ['signature' => '<code>X-BioHop-Signature</code>', 'prefix' => '<code>sha256=</code>', 'body' => '<code>timestamp.body</code>', 'timestamp' => '<code>X-BioHop-Timestamp</code>']) !!}</p>
            <div class="flex items-center gap-2">
                <button type="button" class="btn btn-secondary text-sm py-1.5" :disabled="busy" @click="post('/test', $tr('Test sent. It shows below in a moment.'))">{{ __('Send a test') }}</button>
                <span class="text-xs editor-text-muted" x-text="msg" role="status"></span>
            </div>
            <ul class="be-versions" x-show="info.deliveries.length">
                <template x-for="d in info.deliveries" :key="d.id">
                    <li>
                        <span><b x-text="d.event + ' · ' + (d.status === 'sent' ? $tr('delivered') : d.status === 'pending' ? $tr('will try again') : $tr('failed'))"></b><small x-text="when(d.created_at) + ' · ' + $tr('tries: :count', { count: d.attempts }) + (d.http_code ? ' · HTTP ' + d.http_code : '') + (d.error ? ' · ' + d.error : '')"></small></span>
                        <button type="button" class="btn btn-secondary text-xs py-1 px-2" :disabled="busy" x-show="d.status !== 'sent'" @click="busy = true; fetch(bioEditorUrl('/webhook/' + d.id + '/resend'), { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' } }).then(() => load()).finally(() => busy = false)">{{ __('Send again') }}</button>
                    </li>
                </template>
            </ul>
        </div>
    </template>
</div>
<!-- Versions -->
<div data-settings-section="safety" x-show="group === 'safety'" x-cloak class="editor-card" x-data="{ versions: [], loaded: false, label: '', busy: false,
        async load() { try { const r = await fetch(bioEditorUrl('/revisions'), { headers: { 'Accept': 'application/json' } }); this.versions = r.ok ? await r.json() : []; } catch (e) { this.versions = []; } this.loaded = true; },
        when(iso) { return new Date(iso).toLocaleString([], { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }); },
        async save() { this.busy = true; await fetch(bioEditorUrl('/revisions'), { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.head.querySelector('meta[name=csrf-token]')?.content || '', 'Accept': 'application/json' }, body: JSON.stringify({ label: this.label }) }); this.label = ''; this.busy = false; await this.load(); },
        async restore(v, anchor) { if (!(await hopDialog.confirm({ title: @js(__('Bring back this version?')), message: @js(__('The version from :when replaces the page. Your page as it is now is saved as a version first, so you can undo this.')).replace(':when', this.when(v.created_at)), ok: @js(__('Restore')), anchor }))) return; this.busy = true; const r = await fetch(bioEditorUrl('/revisions/' + v.id + '/restore'), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.head.querySelector('meta[name=csrf-token]')?.content || '', 'Accept': 'application/json' } }); if (r.ok) { window.location.reload(); } else { this.busy = false; hopDialog.alert({ title: @js(__('Could not restore this version.')), message: @js(__('Nothing was changed. Try again in a moment.')) }); } } }" x-init="$watch('activeTab', t => { if (t === 'settings' && !loaded) load(); }); if (activeTab === 'settings') load();">
    <div class="editor-card-header">
        <h3 class="editor-card-title">{{ __('Versions') }}</h3>
    </div>
    <p class="text-xs editor-text-muted mb-3">{{ __('BioHop keeps a version before each editing session, and you can save one by name before a big change (a campaign, a redesign). Restoring brings back the design, text and blocks; the address, publishing, password, tracking and click counts stay as they are. Blocks added after a version are archived, not deleted. The last 30 are kept.') }}</p>
    <div class="flex gap-2 mb-3">
        <input type="text" maxlength="60" x-model="label" class="form-input text-sm" placeholder="{{ __('Name this version, e.g. Before the sale') }}" aria-label="{{ __('Version name') }}" autocomplete="off">
        <button type="button" class="btn btn-secondary text-sm py-2 shrink-0" :disabled="busy" @click="save()">{{ __('Save a version') }}</button>
    </div>
    <p class="text-xs editor-text-muted" x-show="loaded && !versions.length">{{ __('No versions yet. The first one is taken when you next change something.') }}</p>
    <ul class="be-versions" x-show="versions.length">
        <template x-for="v in versions" :key="v.id">
            <li>
                <span><b x-text="v.label || $tr('Automatic version')"></b><small x-text="when(v.created_at) + ' · ' + $tr('blocks: :count', { count: v.blocks_count })"></small></span>
                <button type="button" class="btn btn-secondary text-xs py-1 px-2" :disabled="busy" @click="restore(v, $el)">{{ __('Restore') }}</button>
            </li>
        </template>
    </ul>
</div>
<!-- Floating button -->
<div data-settings-section="tools" x-show="group === 'tools'" x-cloak class="editor-card">
    <div class="editor-card-header">
        <h3 class="editor-card-title">{{ __('Floating button') }}</h3>
    </div>
    <p class="text-xs editor-text-muted mb-3">{{ __('One button that stays in the corner while visitors scroll: chat with you on WhatsApp, or open any address.') }}</p>
    <div class="flex gap-2 mb-3" role="radiogroup" aria-label="{{ __('Floating button') }}">
        <template x-for="t in [['none',$tr('Off')],['whatsapp','WhatsApp'],['custom',$tr('Link')]]" :key="t[0]">
            <button type="button" role="radio" :aria-checked="(bioPage.fab_type || 'none') === t[0]" @click="bioPage.fab_type = t[0]" class="btn btn-secondary text-sm py-1.5 flex-1" :class="{ 'ring-2 ring-blue-500': (bioPage.fab_type || 'none') === t[0] }" x-text="t[1]"></button>
        </template>
    </div>
    <div class="grid gap-3 sm:grid-cols-2" x-show="(bioPage.fab_type || 'none') !== 'none'" x-transition>
        <div class="form-group">
            <label for="bfsettin-f1" class="form-label" x-text="bioPage.fab_type === 'whatsapp' ? $tr('WhatsApp number') : $tr('Address')"></label>
            <input id="bfsettin-f1" type="text" maxlength="500" x-model="bioPage.fab_url" class="form-input" :placeholder="bioPage.fab_type === 'whatsapp' ? '+62 812 3456 7890' : 'https://…'" autocomplete="off">
        </div>
        <div class="form-group">
            <label for="bfsettin-f2" class="form-label">{{ __('Button text') }} <span class="editor-text-muted font-normal">{{ __('(optional)') }}</span></label>
            <input id="bfsettin-f2" type="text" maxlength="30" x-model="bioPage.fab_label" class="form-input" :placeholder="bioPage.fab_type === 'whatsapp' ? $tr('Chat') : $tr('Open')" autocomplete="off">
        </div>
    </div>
</div>
<!-- Footer line -->
<div data-settings-section="tools" x-show="group === 'tools'" x-cloak class="editor-card">
    <div class="editor-card-header">
        <h3 class="editor-card-title">{{ __('Footer') }}</h3>
    </div>
    <div class="grid gap-3 sm:grid-cols-2">
        <div class="form-group">
            <label for="bfsettin-8" class="form-label">{{ __('Footer line') }}</label>
            <input id="bfsettin-8" type="text" maxlength="200" x-model="bioPage.footer_note" class="form-input" placeholder="{{ __('Prices in IDR · affiliate links marked') }}" autocomplete="off">
            <p class="text-xs editor-text-muted mt-1">{{ __('A short disclaimer, imprint or thank-you under the blocks.') }}</p>
        </div>
        <div class="form-group">
            <label for="bfsettin-9" class="form-label">{{ __('Footer link') }} <span class="editor-text-muted font-normal">{{ __('(optional)') }}</span></label>
            <input id="bfsettin-9" type="url" x-model="bioPage.footer_url" class="form-input" placeholder="https://your-site.example/terms" autocomplete="off">
        </div>
    </div>
</div>
<!-- Danger Zone -->
<div data-settings-section="safety" x-show="group === 'safety'" x-cloak class="editor-card border-red-200 dark:border-red-900">
    <div class="editor-card-header">
        <h3 class="editor-card-title text-red-600">{{ __('Delete this page') }}</h3>
    </div>
    <div class="space-y-4">
        <div class="flex items-center justify-between p-4 bg-red-50 dark:bg-red-900/20 rounded-lg">
            <div>
                <p class="font-medium text-red-800 dark:text-red-300">{{ __('Delete page') }}</p>
                <p class="text-sm text-red-600 dark:text-red-400">{{ __('Deletes this page and everything on it for good.') }}</p>
            </div>
            <button type="button" @click="confirmDelete($event)" class="btn btn-danger">
                {{ __('Delete page') }}
            </button>
        </div>
    </div>
</div>
</div>
