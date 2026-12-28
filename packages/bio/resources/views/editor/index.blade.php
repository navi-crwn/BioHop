@extends('layouts.app')
@section('title', 'Edit Bio - ' . $bioPage->title)
@section('container-width', 'max-w-full')
@push('scripts-head')
    @vite('resources/js/editor.js')
@endpush
@section('content')
<p id="bio-storage-warning" role="status" class="mb-3 rounded-xl bg-amber-500/10 p-3 text-sm text-amber-700 dark:text-amber-300" hidden></p>
{{-- The page's data as JSON: parsed by resources/js/editor.js (cached), not printed into a 3,000-line inline script. --}}
@php
    $editorConfig = [
        'bioPage' => \Illuminate\Support\Arr::except($bioPage->toArray(), ['links']),
        'blocks' => $bioPage->links->whereNull('archived_at')->sortBy('order')->values()->each(fn ($l) => in_array($l->type, ['product', 'goal'], true) ? $l->setAttribute('content_version', $l->contentVersion()) : null),
        'archived' => $bioPage->links->whereNotNull('archived_at')->sortByDesc('archived_at')->values(),
        'platforms' => config('brands.platforms', []),
        'themes' => \Hop\Bio\Support\BioThemes::picker(),
        'defaults' => config('bio-themes.defaults'),
        'previewUrl' => route('bio.preview', $bioPage),
        'publicBase' => public_url('b'),
        'socialMax' => \Hop\Bio\Models\BioPage::SOCIAL_MAX,
        // Set for one request by the pages that create a page: the editor then opens with the "not on Google yet" notice.
        'rulesZone' => $bioPage->user?->timezone ?: config('app.timezone'), // what hours without a stored zone run in (BioLink::rulesTimezone)
        'indexingNotice' => (bool) session('bio_indexing_notice'),
        // What a moderator switched off or marked, and why (App\Support\Moderation).
        'moderation' => ['blocks' => (object) $moderation['blocks'], 'markText' => $moderation['mark'] === 'none' ? null : \Hop\Bio\Http\Controllers\BioPageController::markMessage($moderation['mark'])] + $moderation,
        // The editor's confirm dialogs (resources/js/dialogs.js): titles and messages in the member's language.
        // Block picker texts that come from the server so they are translated (the rest of the catalogue is in editor.js).
        'blockText' => ['audio' => [__('Audio clip'), __('Your own recording, up to :size MB', ['size' => \Hop\Bio\Support\UploadLimits::mb('audio')])], 'music' => [__('Music'), __('Spotify, SoundCloud, Apple Music or YouTube Music')], 'pay' => [__('Receive payment'), __('A QR code for your bank or wallet')]],
        // What the block editor calls each kind of block, and the line that marks the end of a collection.
        'blockNames' => ['edit' => __('Edit :block'), 'brand' => __(':brand link'), 'end' => __('End of :collection'), 'names' => ['link button' => __('link button'), 'YouTube video' => __('YouTube video'), 'video' => __('video'), 'Spotify player' => __('Spotify player'), 'SoundCloud player' => __('SoundCloud player'), 'music player' => __('music player'), 'text' => __('text'), 'picture' => __('picture'), 'heading' => __('heading'), 'divider' => __('divider'), 'space' => __('space'), 'contact card' => __('contact card'), 'custom HTML' => __('custom HTML'), 'countdown' => __('countdown'), 'map' => __('map'), 'questions and answers' => __('questions and answers'), 'email button' => __('email button'), 'code or coupon' => __('code or coupon'), 'product' => __('product'), 'collection' => __('collection'), 'app download' => __('app download'), 'goal bar' => __('goal bar'), 'audio file' => __('audio file'), 'picture carousel' => __('picture carousel'), 'PDF file' => __('PDF file'), 'sign-up form' => __('sign-up form'), 'latest posts' => __('latest posts'), 'poll' => __('poll'), 'payment' => __('payment'), 'WhatsApp button (retired)' => __('WhatsApp button (retired)'), 'block' => __('block')], 'hints' => ['A button that opens an address' => __('A button that opens an address'), 'Plays a YouTube video on your page' => __('Plays a YouTube video on your page'), 'Plays a YouTube or Vimeo video on your page' => __('Plays a YouTube or Vimeo video on your page'), 'Empty space between blocks' => __('Empty space between blocks'), 'A line between blocks; it also ends a collection' => __('A line between blocks; it also ends a collection'), 'Groups the blocks right below it' => __('Groups the blocks right below it'), 'A title above a group of blocks' => __('A title above a group of blocks')]],
        'hasPassword' => filled($bioPage->password),
        // The receive-payment block: the module's own format list with its forms (resources/pay/formats.json), and the words for them.
        'pay' => ['labels' => \Hop\Bio\Support\PayBlock::labels(), 'msgs' => \Hop\Bio\Support\PayBlock::messages(), 'rounded' => __('The amount was rounded to the currency\'s smallest unit.')],
        'dialogs' => [
            'deletePage' => ['title' => __('Delete this page?'), 'message' => __('The page, its blocks and its click counts are deleted for good. This cannot be undone.')],
            'renamePage' => ['title' => __('Change the address to :slug?'), 'message' => __('The old address stops working right away, also on printed QR codes and in links you already shared. Nobody else can take it for 90 days, so you can change back until then.'), 'ok' => __('Change address')],
            'deleteBlock' => ['title' => __('Delete this block?'), 'message' => __('Its click count is deleted with it. Archive keeps the clicks and can be undone.')],
            'deleteBlocks' => ['title' => __('Delete :count blocks?'), 'message' => __('Their click counts are deleted with them. Archive keeps the clicks and can be undone.'), 'ok' => __('Delete :count blocks')],
            'deleteArchived' => ['title' => __('Delete this archived block for good?'), 'message' => __('Its click count is deleted with it. This cannot be undone.')],
            'resetPoll' => ['title' => __('Delete every vote of this poll?'), 'message' => __('This cannot be undone.'), 'ok' => __('Delete votes')],
            'deleteLeads' => ['title' => __('Delete every entry of this form?'), 'message' => __('This cannot be undone.'), 'ok' => __('Delete entries')],
        ],
        'pages' => auth()->user()->bioPages()->orderBy('title')->get(['slug', 'title'])->map(fn ($p) => ['slug' => $p->slug, 'title' => $p->title])->values(),
        'familyHosts' => \App\Bio\FamilyUrls::hosts(),
        // Said before uploading an SVG where only pictures are taken (profile picture, images, cover, background, favicon).
        'uploads' => ['rasterOnly' => __('SVG cannot be used here. Use a PNG, JPG, WebP or GIF picture.'), 'tooLarge' => __('The file is too large.'), 'failed' => __('Upload failed'), 'imageFailed' => __('Failed to upload image: :reason'), 'max' => $uploadMax = \Hop\Bio\Support\UploadLimits::bytes(), 'tooBig' => collect($uploadMax)->map(fn ($bytes, $kind) => \Hop\Bio\Support\UploadLimits::message($kind))->all()],
        // Drag and drop of blocks and social icons: a refused drop, an expired session, a block that no longer exists,
        // a new order that could not be saved, and the screen-reader line after a move (:name, :position, :total).
        'reorder' => [
            'refused' => __('That move could not be applied. The list was refreshed; try again.'),
            'expired' => __('Your session expired. Reload the page and sign in again.'),
            'gone' => __('A block of this page no longer exists. The page is reloading.'),
            'saveFailed' => __('Could not save the new order. Click Save to retry.'),
            'moved' => __(':name moved to position :position of :total'),
            'conflict' => __('This page was changed in another tab or window. Reload the editor to get the latest version.'),
        ],
        // Words of the block form's sections and its checks, and of the Settings sections.
        'ui' => [
            'tabContent' => __('Content'), 'tabLook' => __('Look'), 'tabSchedule' => __('Schedule'), 'tabAdvanced' => __('Advanced'), 'blockTabs' => __('Block sections'),
            'needsAddress' => __('Add an address first. A button without one opens nothing.'),
            'scheduleOrder' => __('The end time must be after the time it goes live.'),
            'musicRequired' => __('Music URL is required'), 'musicInvalid' => __('Please enter a Spotify, SoundCloud, Apple Music or YouTube Music URL'),
            'setSearch' => __('Search & sharing'), 'setPrivacy' => __('Privacy'), 'setTools' => __('Tools'), 'setSafety' => __('Versions'),
        ],
        'rename' => ['done' => __('The page has its new address.'), 'failed' => __('The address could not be changed. Try again.'), 'wait' => __('Please wait for the current save, then try again.')],
        // The link picker (LinkHop): what to say when the list cannot be loaded.
        'linkhop' => ['failed' => __('LinkHop is not reachable right now. You can still paste any URL.')],
        // "Choose from PixelHop" (BIO_PIXELHOP_PICKER): the proxy route and the words the dialog needs; null = uploads only.
        'pixelhop' => \Hop\Bio\Support\PixelHopMedia::enabled() ? [
            'url' => route('bio.media.pixelhop'),
            'hosts' => \Hop\Bio\Support\PixelHopMedia::hosts(),
            'strings' => [
                'empty' => __('No pictures in PixelHop yet. Upload one there, or upload a file here.'),
                'emptyPdf' => __('No PDFs in PixelHop yet.'),
                'failed' => __('PixelHop is not reachable right now. You can still upload a picture.'),
                'picked' => __('Picture added from PixelHop'),
                'hotlinks' => __('In PixelHop you block showing your pictures on other websites, so they will not appear on this page. Change that in PixelHop settings first.'),
                'full' => __('The carousel already has 10 pictures.'),
            ],
        ] : null,
    ];
@endphp
@include('bio::partials.slug-rule')
@include('bio::partials.script-words')
<script type="application/json" id="bio-editor-config">{!! json_encode($editorConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
<div class="bio-editor" :class="{ 'preview-open': previewOpen }" x-data="window.bioEditorV2()" @keydown.escape.window="previewOpen = false" @keydown.window="if ((($event.metaKey || $event.ctrlKey) && $event.key.toLowerCase() === 'k')) { $event.preventDefault(); paletteOpen ? closePalette() : openPalette(); }">
    <div class="sr-only" role="status" aria-live="polite" aria-atomic="true" x-text="announcement"></div>
    <!-- Fake fields to prevent browser password autofill -->
    <input type="text" name="fake_username" style="display:none !important" tabindex="-1" autocomplete="username">
    <input type="password" name="fake_password" style="display:none !important" tabindex="-1" autocomplete="new-password">
    @if (session('success'))
        <div class="mb-3"><x-flash /></div>
    @endif
    <div class="be-grid" autocomplete="off">
        <section class="be-main" aria-label="{{ __('Page editor') }}">
            <div class="be-head">
                <div class="be-title">
                    <a href="{{ route('bio.index') }}" @click.prevent="handleNavigation('{{ route('bio.index') }}')" class="be-iconbtn" aria-label="{{ __('Back to bio pages') }}">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                    </a>
                    <div class="min-w-0">
                        <div class="relative flex items-center gap-1" x-data="{ pagesOpen: false }" @click.outside="pagesOpen = false" @keydown.escape="pagesOpen = false">
                            <h1 x-text="bioPage.title || $tr('Untitled')"></h1>
                            <button type="button" class="be-iconbtn" x-show="pages.length > 1" @click="pagesOpen = !pagesOpen" :aria-expanded="pagesOpen" aria-haspopup="menu" aria-label="{{ __('Switch to another page') }}">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" style="width:14px;height:14px"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="pagesOpen" x-cloak x-transition class="be-pages-menu" role="menu">
                                <template x-for="pg in pages" :key="pg.slug">
                                    <button type="button" role="menuitem" class="be-pages-item" :class="{ 'is-current': pg.slug === bioPage.slug }" @click="pagesOpen = false; pg.slug !== bioPage.slug && handleNavigation('/bio/' + encodeURIComponent(pg.slug) + '/edit')"><b x-text="pg.title || pg.slug"></b><small x-text="'/b/' + pg.slug"></small></button>
                                </template>
                            </div>
                        </div>
                        <a :href="visitUrl()" target="_blank" rel="noopener" class="be-url">
                            <span x-text="'{{ public_host() }}/b/' + bioPage.slug"></span>
                            <svg class="h-3 w-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        </a>
                    </div>
                </div>
                <div class="be-actions">
                    <span class="be-state" :data-state="saveState" role="status" aria-live="polite">
                        <i aria-hidden="true"></i>
                        <span x-text="saveState === 'saving' ? $tr('Saving…') : saveState === 'error' ? $tr('Not saved') : saveState === 'dirty' ? (autosave ? $tr('Saving soon…') : $tr('Unsaved changes')) : $tr('All changes saved')"></span>
                    </span>
                    <button type="button" class="be-iconbtn be-kbd" @click="openPalette()" title="{{ __('Commands (Ctrl or Cmd + K)') }}" aria-label="{{ __('Open the command palette') }}" aria-keyshortcuts="Control+K Meta+K">
                        <span aria-hidden="true">⌘K</span>
                    </button>
                    <button type="button" class="be-iconbtn be-copy" :class="{ 'is-copied': copied }" @click="copyPageUrl()" :title="copied ? @js(__('Copied')) : @js(__('Copy page link'))" :aria-label="copied ? @js(__('Copied')) : @js(__('Copy page link'))" aria-live="polite">
                        <svg x-show="!copied" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                        <svg x-show="copied" x-cloak fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M5 13l4 4L19 7"/></svg>
                        <span class="be-copy-label" x-show="copied" x-cloak>{{ __('Copied') }}</span>
                    </button>
                    <button type="button" class="be-iconbtn" @click="toggleAutosave()" :aria-pressed="autosave" :title="autosave ? $tr('Autosave is on') : $tr('Autosave is off')" :aria-label="autosave ? $tr('Turn autosave off') : $tr('Turn autosave on')">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" :style="autosave ? '' : 'opacity:.4'"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h5M20 20v-5h-5M5.6 15a7 7 0 0012.7 1.5M18.4 9A7 7 0 005.7 7.5"/></svg>
                    </button>
                    <button type="button" @click="_autoBlocked = false; saveBioPage()" :disabled="saving || !hasUnsavedChanges" class="be-save">
                        <svg x-show="!saving" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M5 13l4 4L19 7"/></svg>
                        <span class="be-save-label" x-text="saving ? $tr('Saving…') : hasUnsavedChanges ? $tr('Save') : $tr('Saved')"></span>
                    </button>
                </div>
            </div>
            <div x-show="saveError" x-cloak class="be-error" role="alert">
                <div class="min-w-0"><strong>{{ __('Couldn’t save.') }}</strong> <span x-text="saveError"></span></div>
                <button type="button" @click="_autoBlocked = false; saveBioPage()" :disabled="saving">{{ __('Try again') }}</button>
            </div>
            <div class="editor-tabs" role="tablist" aria-label="{{ __('Editor sections') }}" @keydown.arrow-right.prevent="cycleTab(1)" @keydown.arrow-left.prevent="cycleTab(-1)" @keydown.home.prevent="cycleTab(0, true)" @keydown.end.prevent="cycleTab(4, true)">
            <button type="button" @click="activeTab = 'profile'; $el.scrollIntoView({ inline: 'nearest', block: 'nearest' })" :class="{ 'active': activeTab === 'profile' }" class="editor-tab" role="tab" id="editor-tab-profile" aria-controls="editor-panel-profile" :aria-selected="activeTab === 'profile'" :tabindex="activeTab === 'profile' ? 0 : -1">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                {{ __('Profile') }}
            </button>
            <button type="button" @click="activeTab = 'links'; $el.scrollIntoView({ inline: 'nearest', block: 'nearest' })" :class="{ 'active': activeTab === 'links' }" class="editor-tab" role="tab" id="editor-tab-links" aria-controls="editor-panel-links" :aria-selected="activeTab === 'links'" :tabindex="activeTab === 'links' ? 0 : -1">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                {{ __('Build') }}
            </button>
            <button type="button" @click="activeTab = 'socials'; $el.scrollIntoView({ inline: 'nearest', block: 'nearest' })" :class="{ 'active': activeTab === 'socials' }" class="editor-tab" role="tab" id="editor-tab-socials" aria-controls="editor-panel-socials" :aria-selected="activeTab === 'socials'" :tabindex="activeTab === 'socials' ? 0 : -1">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                {{ __('Socials') }}
            </button>
            <button type="button" @click="activeTab = 'appearance'; $el.scrollIntoView({ inline: 'nearest', block: 'nearest' })" :class="{ 'active': activeTab === 'appearance' }" class="editor-tab" role="tab" id="editor-tab-appearance" aria-controls="editor-panel-appearance" :aria-selected="activeTab === 'appearance'" :tabindex="activeTab === 'appearance' ? 0 : -1">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01"/></svg>
                {{ __('Design') }}
            </button>
            <button type="button" @click="activeTab = 'settings'; $el.scrollIntoView({ inline: 'nearest', block: 'nearest' })" :class="{ 'active': activeTab === 'settings' }" class="editor-tab" role="tab" id="editor-tab-settings" aria-controls="editor-panel-settings" :aria-selected="activeTab === 'settings'" :tabindex="activeTab === 'settings' ? 0 : -1">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065zM15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                {{ __('Settings') }}
            </button>
            </div>
            <div class="tab-content">
            <div x-show="activeTab === 'profile'" x-cloak role="tabpanel" id="editor-panel-profile" aria-labelledby="editor-tab-profile" tabindex="0">
                @include('bio::editor.profile-tab')
            </div>
            <div x-show="activeTab === 'links'" x-cloak role="tabpanel" id="editor-panel-links" aria-labelledby="editor-tab-links" tabindex="0">
                @include('bio::editor.links-tab')
            </div>
            <div x-show="activeTab === 'socials'" x-cloak role="tabpanel" id="editor-panel-socials" aria-labelledby="editor-tab-socials" tabindex="0">
                @include('bio::editor.socials-tab')
            </div>
            <div x-show="activeTab === 'appearance'" x-cloak role="tabpanel" id="editor-panel-appearance" aria-labelledby="editor-tab-appearance" tabindex="0">
                @include('bio::editor.appearance-tab')
            </div>
            <div x-show="activeTab === 'settings'" x-cloak role="tabpanel" id="editor-panel-settings" aria-labelledby="editor-tab-settings" tabindex="0">
                @include('bio::editor.settings-tab')
            </div>
            </div>
        </section>
        <aside class="be-preview" aria-label="{{ __('Live preview') }}">
            <div class="be-preview-bar">
                <span class="flex items-center gap-2">{{ __('Live preview') }}
                    <span class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                        <button type="button" class="be-health" :class="'is-' + pageHealth().level" @click="open = !open" :aria-expanded="open" aria-label="{{ __('Page speed details') }}">
                            <span aria-hidden="true">⚡</span> <span x-text="pageHealth().score"></span><small>/100</small>
                        </button>
                        <div class="be-health-pop" x-show="open" x-cloak x-transition role="dialog" aria-label="{{ __('Page speed') }}">
                            <b x-text="pageHealth().label"></b>
                            <p class="text-xs editor-text-muted" x-text="pageHealth().summary"></p>
                            <ul>
                                <template x-for="t in pageHealth().tips" :key="t"><li x-text="t"></li></template>
                            </ul>
                            <p class="text-xs editor-text-muted" x-show="!pageHealth().tips.length">{{ __('Nothing to fix. Visitors on a weak connection will see your page quickly.') }}</p>
                        </div>
                    </span>
                </span>
                <span class="flex items-center gap-3">
                    <a x-show="bioPage.is_published" :href="visitUrl()" target="_blank" rel="noopener">{{ __('Open in new tab') }}
                        <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    </a>
                    <button type="button" class="be-iconbtn be-preview-close" @click="previewOpen = false" aria-label="{{ __('Close preview') }}">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </span>
            </div>
            <div class="be-preview-stage">
                <div class="mobile-frame">
                    <div class="mobile-frame-inner">
                        <iframe title="{{ __('Live preview of your bio page') }}" x-ref="previewFrame" :src="previewUrl" :style="previewHeight ? 'height:' + previewHeight + 'px' : ''" scrolling="no" @load="onPreviewLoad()"></iframe>
                    </div>
                </div>
            </div>
        </aside>
    </div>
    <button type="button" class="be-fab" @click="previewOpen = true">
        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5c-4.5 0-8.3 2.9-9.5 7 1.2 4.1 5 7 9.5 7s8.3-2.9 9.5-7C20.3 7.9 16.5 5 12 5zm0 10a3 3 0 100-6 3 3 0 000 6z"/></svg>
        {{ __('Preview') }}
    </button>
    <!-- Modals: each is created when it opens and removed when it closes, so the page stays small -->
    <!-- Link Icon Picker Modal -->
    <template x-if="showIconPicker">
    <div class="modal-overlay" @click.self="showIconPicker = false" style="z-index: 10001;">
        <div class="modal-content" x-modal="showIconPicker" style="max-width: 560px;" @click.stop>
            <div class="modal-header">
                <h3 class="modal-title">{{ __('Choose icon') }}</h3>
                <button type="button" @click.prevent.stop="showIconPicker = false" class="modal-close" aria-label="{{ __('Close') }}">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body p-0">
                <!-- Custom Icon Upload -->
                <div class="p-4" style="border-bottom: 1px solid var(--editor-border); background: var(--editor-card-bg);">
                    <label class="block mb-2">
                        <span class="text-sm font-medium editor-text-muted">{{ __('Upload your own icon') }}</span>
                    </label>
                    <div class="flex gap-2">
                        <input aria-label="{{ __('Upload your own icon') }}" type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/bmp,image/svg+xml,.svg" @change="uploadCustomIcon($event)" 
                               class="flex-1 text-sm editor-text-muted file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-blue-600 file:text-white file:font-medium hover:file:bg-blue-700">
                    </div>
                    <p class="text-xs editor-text-muted mt-1">{{ __('PNG, JPG or SVG, up to :size MB.', ['size' => \Hop\Bio\Support\UploadLimits::mb('icon')]) }}</p>
                    @if (\Hop\Bio\Support\PixelHopMedia::enabled())
                    <button type="button" x-show="pixelhopAvailable()" @click="openPixelHop('icon')" class="btn btn-secondary w-full text-sm py-2 mt-2">{{ __('Choose from PixelHop') }}</button>
                    @endif
                </div>
                <!-- Search -->
                <div class="p-4" style="border-bottom: 1px solid var(--editor-border);">
                    <input aria-label="{{ __('Search icons') }}" type="text" x-model="iconSearch" placeholder="{{ __('Search icons') }}" class="form-input">
                </div>
                <!-- Icon Grid - 4 columns -->
                <div class="p-4 max-h-80 overflow-y-auto">
                    <div class="grid grid-cols-4 gap-3">
                        <template x-for="(brand, id) in filteredBrands" :key="id">
                            <button @click="setBlockIcon(id)" 
                                    :class="{ 'ring-2 ring-blue-500 var(--editor-hover-bg)': editingBlock && editingBlock.brand === id }"
                                    class="p-3 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-700 border border-(--editor-border) hover:border-(--editor-border) transition-colors flex flex-col items-center gap-2">
                                <div class="w-10 h-10 rounded-lg flex items-center justify-center" :style="{ backgroundColor: brand.color || '#6b7280' }">
                                    <img :src="'/images/brands/' + (brand.icon || id + '.svg') + '?v=20251212'" class="w-6 h-6" style="filter: brightness(0) invert(1);" data-fallback="hide">
                                </div>
                                <span class="text-xs editor-text-muted truncate w-full text-center" x-text="brand.name"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </template>
    <template x-if="editingBlock">
    <div class="modal-overlay" @click.self="closeBlockEditor()">
        <div class="modal-content" x-modal="editingBlock" data-modal-close="closeBlockEditor()" @click.stop>
            <div class="modal-header">
                <button type="button" x-show="editingBlock?.is_new" @click="backToAddBlock()" class="be-backbtn" x-cloak>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                    {{ __('Back') }}
                </button>
                <h3 class="modal-title" x-text="editTitle(editingBlock)">{{ __('Edit :block', ['block' => __('block')]) }}</h3>
                <button @click="closeBlockEditor()" class="modal-close" aria-label="{{ __('Close') }}">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <template x-if="editingBlock">
                    <div class="space-y-4">
                        <nav class="be-design-nav" role="tablist" :aria-label="blockTabLabel('aria')" x-show="blockTabs().length > 1" x-cloak>
                            <template x-for="t in blockTabs()" :key="t[0]">
                                <button type="button" role="tab" :id="'block-tab-' + t[0]" :aria-selected="String(blockTab === t[0])" :tabindex="blockTab === t[0] ? 0 : -1" :class="{ 'is-active': blockTab === t[0] }" @click="blockTab = t[0]" x-text="blockTabLabel(t[0])"></button>
                            </template>
                        </nav>
                        <div x-show="blockTab === 'content'" class="space-y-4">
                        <div class="flex items-center gap-3 p-3 rounded-lg" style="background: var(--editor-card-bg)">
                            <div class="w-10 h-10 rounded-lg flex items-center justify-center" 
                                 :style="{ backgroundColor: editingBlock?.brand ? getPlatformColor(editingBlock?.brand) : '#6366f1' }">
                                <template x-if="editingBlock?.brand">
                                    <img :src="getPlatformIcon(editingBlock?.brand)" class="w-5 h-5" style="filter: brightness(0) invert(1);">
                                </template>
                                <template x-if="!editingBlock?.brand">
                                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                                    </svg>
                                </template>
                            </div>
                            <div>
                                <div class="text-sm font-medium editor-text" x-text="editingBlock?.brand ? brands[editingBlock?.brand]?.name : ((n) => n.charAt(0).toUpperCase() + n.slice(1))(blockTypeName(editingBlock?.type))"></div>
                                <div class="text-xs editor-text-muted" x-show="blockTypeHint(editingBlock?.type)" x-text="blockTypeHint(editingBlock?.type)"></div>
                            </div>
                        </div>
                        <div class="form-group" x-show="!['spacer', 'divider'].includes(editingBlock?.type)">
                            <label for="bfindex-1" class="form-label">{{ __('Title') }}</label>
                            <input maxlength="100" id="bfindex-1" type="text" x-model="editingBlock.title" class="form-input" placeholder="{{ __('Button title') }}" autocomplete="off" data-lpignore="true" data-form-type="other">
                        </div>
                        <template x-if="editingBlock && editingBlock?.type === 'link'">
                            <div class="space-y-4">
                                <!-- Link Mode Selection (Only for Custom Links) -->
                                <template x-if="!editingBlock?.brand">
                                    <div class="form-group mb-4">
                                        <div class="flex gap-6">
                                            <label class="flex items-center gap-2 cursor-pointer">
                                                <input type="radio" name="link_mode" value="create" x-model="linkInputMode" class="text-blue-600 focus:ring-blue-500">
                                                <span class="text-sm font-medium text-slate-700 dark:text-slate-300">{{ __('New address') }}</span>
                                            </label>
                                            <label class="flex items-center gap-2 cursor-pointer">
                                                <input type="radio" name="link_mode" value="existing" x-model="linkInputMode" class="text-blue-600 focus:ring-blue-500">
                                                <span class="text-sm font-medium text-slate-700 dark:text-slate-300">{{ __('From my links') }}</span>
                                            </label>
                                        </div>
                                    </div>
                                </template>
                                <div class="form-group">
                                    <!-- Create New Mode -->
                                    <template x-if="editingBlock?.brand || linkInputMode === 'create'">
                                        <div>
                                            <label for="bfindex-2" class="form-label" x-text="editingBlock?.brand ? 'URL' : $tr('Address')"></label>
                                            <input id="bfindex-2" type="text" :value="editingBlock?.url ?? ''"
                                                @input="if (editingBlock) { editingBlock.url = $event.target.value; validatePlatformUrl(editingBlock) }"
                                                @blur="processUrl(editingBlock, true); validatePlatformUrl(editingBlock)"
                                                class="form-input" 
                                                :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': editingBlock?._urlError }"
                                                :placeholder="editingBlock?.brand ? brands[editingBlock?.brand]?.placeholder : 'ex. https://longurl.com'"
                                                autocomplete="off" data-lpignore="true" data-form-type="other">
                                            <p class="text-xs mt-1" :class="editingBlock?._urlError ? 'text-red-400' : 'editor-text-muted'">
                                                <template x-if="editingBlock?._urlError">
                                                    <span x-text="editingBlock?._urlError"></span>
                                                </template>
                                                <template x-if="!editingBlock?._urlError && !editingBlock?.brand && !editingBlock?._shortened">
                                                    <span>{{ __('Saved as typed. A short link is made only when you ask for one.') }}</span>
                                                </template>
                                                <template x-if="!editingBlock?._urlError && editingBlock?._shortened">
                                                    <span>{{ __('Short link in place of the long address.') }} <button type="button" class="underline" @click="undoShortenEditing()">{{ __('Undo') }}</button></span>
                                                </template>
                                            </p>
                                            <button type="button" class="btn btn-secondary text-sm py-2 w-full mt-2" x-show="canShortenEditing()" :disabled="shortening" @click="shortenEditingUrl()" data-shorten-url>
                                                <span x-text="shortening ? @js(__('Asking LinkHop…')) : @js(__('Shorten this URL'))"></span>
                                            </button>
                                        </div>
                                    </template>
                                    <!-- Select Existing Mode -->
                                    <template x-if="!editingBlock?.brand && linkInputMode === 'existing'">
                                        <div class="relative" @click.outside="libraryLinks = []; librarySearch = ''">
                                            <label class="form-label" for="link-library-inline">{{ __('Select a link') }}</label>
                                            <!-- Selected Link Display -->
                                            <template x-if="editingBlock?.url && !librarySearch">
                                                <div class="mb-3 p-3 bg-blue-50 dark:bg-blue-900/20 border border-blue-100 dark:border-blue-800 rounded-lg flex items-center justify-between group">
                                                    <div class="overflow-hidden">
                                                        <div class="text-xs text-blue-600 dark:text-blue-400 font-medium mb-0.5">{{ __('Selected link') }}</div>
                                                        <div class="text-sm font-medium truncate" x-text="editingBlock?.title || @js(__('Untitled'))"></div>
                                                        <div class="text-xs text-slate-500 truncate" x-text="editingBlock?.url"></div>
                                                    </div>
                                                    <button type="button" aria-label="{{ __('Clear selected link') }}" @click="editingBlock.url = ''; editingBlock.title = '';" class="p-1 hover:bg-blue-100 dark:hover:bg-blue-800 rounded-sm text-blue-600 dark:text-blue-400">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                                        </svg>
                                                    </button>
                                                </div>
                                            </template>
                                            <div class="relative" x-show="!editingBlock?.url || librarySearch">
                                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                                    <svg class="h-5 w-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                                    </svg>
                                                </div>
                                                <input id="link-library-inline" type="search" autocomplete="off"
                                                    x-model="librarySearch"  
                                                    @input.debounce.300ms="librarySearch ? fetchLibraryLinks() : (libraryLinks = [])"
                                                    @focus="librarySearch ? fetchLibraryLinks() : null"
                                                    class="form-input pl-10" 
                                                    placeholder="{{ __('Type to search your short links…') }}">
                                            </div>
                                            <!-- Inline Results Dropdown -->
                                            <div x-show="librarySearch.length > 0 || (libraryLinks.length > 0 && !editingBlock?.url)" 
                                                 class="absolute z-60 w-full mt-1 bg-white dark:bg-slate-800 rounded-lg shadow-lg border border-slate-200 dark:border-slate-700 max-h-60 overflow-y-auto custom-scrollbar">
                                                <div role="status" aria-live="polite">
                                                    <template x-if="libraryLoading">
                                                        <div class="p-4 text-center text-sm text-slate-500">{{ __('Loading…') }}</div>
                                                    </template>
                                                    <template x-if="!libraryLoading && libraryError">
                                                        <div class="p-4 text-center text-sm text-red-700 dark:text-red-300" x-text="libraryError"></div>
                                                    </template>
                                                    <template x-if="!libraryLoading && !libraryError && libraryLinks.length === 0">
                                                        <div class="p-4 text-center text-sm text-slate-500">{{ __('No links found') }}</div>
                                                    </template>
                                                </div>
                                                <template x-for="link in libraryLinks" :key="link.id">
                                                    <button type="button" @click="selectLibraryLink(link)"
                                                            class="w-full text-left px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-700/50 focus-visible:bg-slate-50 dark:focus-visible:bg-slate-700/50 transition-colors group">
                                                        <div class="flex justify-between items-start mb-1">
                                                            <span class="font-medium text-sm text-slate-900 dark:text-white group-hover:text-blue-600" x-text="link.title || @js(__('Untitled'))"></span>
                                                            <span class="text-[10px] px-1.5 py-0.5 rounded-sm bg-blue-50 text-blue-700 dark:bg-blue-900/20 dark:text-blue-300 font-mono">{{ __('Short link') }}</span>
                                                        </div>
                                                        <div class="text-xs text-blue-700 dark:text-blue-300 font-mono truncate" x-text="link.short_url"></div>
                                                        <div class="text-xs text-slate-500 truncate" x-text="link.url"></div>
                                                    </button>
                                                </template>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                                <!-- Icon Picker - Only for Custom Links (no brand) -->
                                <template x-if="!editingBlock?.brand">
                                    <div class="form-group">
                                        <label class="form-label">{{ __('Icon') }}</label>
                                        <button type="button" 
                                                @click.prevent.stop="openIconPickerSafe(editingBlock)" 
                                                data-tile class="w-full flex items-center gap-3 p-3 option-btn rounded-lg transition-colors text-left relative z-10"
                                                style="cursor: pointer; pointer-events: auto;">
                                            <div class="w-10 h-10 rounded-lg flex items-center justify-center shrink-0 transition-colors" 
                                                 :style="{ backgroundColor: '#6366f1' }">
                                                <template x-if="editingBlock?.custom_icon">
                                                    <img :src="editingBlock?.custom_icon" class="w-5 h-5 object-contain">
                                                </template>
                                                <template x-if="!editingBlock?.custom_icon">
                                                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                                                    </svg>
                                                </template>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <div class="text-sm font-medium editor-text truncate" x-text="editingBlock?.custom_icon ? $tr('Custom icon') : $tr('No icon selected')"></div>
                                                <div class="text-xs editor-text-muted">{{ __('Click to change icon') }}</div>
                                            </div>
                                            <svg class="w-5 h-5 editor-text-muted shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                                            </svg>
                                        </button>
                                    </div>
                                </template>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'text'">
                            <div class="form-group">
                                <label class="form-label flex items-center justify-between">
                                    <span>{{ __('Content') }}</span>
                                    <button type="button" @click="openTextEditor(editingBlock)" 
                                            class="text-xs text-indigo-400 hover:text-indigo-300 flex items-center gap-1">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                        {{ __('Large editor') }}
                                    </button>
                                </label>
                                <textarea aria-label="{{ __('Text content') }}" :value="editingBlock?.content ?? ''" @input="editingBlock && (editingBlock.content = $event.target.value)" class="form-input form-textarea" rows="3" placeholder="{{ __('Write your text') }}"></textarea>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'image'">
                            <div class="space-y-4">
                                <div class="form-group" x-show="editingBlock?.content">
                                    <label class="form-label">{{ __('Current picture') }}</label>
                                    <div class="relative w-full h-40 rounded-lg overflow-hidden" style="background: var(--editor-input-bg);">
                                        <img :src="editingBlock?.content" class="w-full h-full object-contain">
                                        <button aria-label="{{ __('Remove picture') }}" type="button" @click="editingBlock.content = ''; editingBlock.thumbnail_url = ''" 
                                                class="absolute top-2 right-2 p-1.5 bg-red-600 hover:bg-red-700 rounded-full text-white">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-5" class="form-label">{{ __('Picture') }}</label>
                                    <div class="space-y-3">
                                        <div class="flex gap-2">
                                            <input id="bfindex-5" type="url" :value="editingBlock?.content ?? ''" @input="editingBlock && (editingBlock.content = editingBlock.thumbnail_url = $event.target.value)" class="form-input flex-1" placeholder="https://example.com/image.jpg">
                                        </div>
                                        <div class="text-center editor-text-muted text-sm">{{ __('or') }}</div>
                                        @if (\Hop\Bio\Support\PixelHopMedia::enabled())
                                        <button type="button" class="btn btn-secondary text-sm py-2 w-full" x-show="pixelhopAvailable()" @click="openPixelHop('image-block')">{{ __('Choose from PixelHop') }}</button>
                                        @endif
                                        <label class="block p-4 border-2 border-dashed border-(--editor-border) hover:border-indigo-500 rounded-lg cursor-pointer transition-colors text-center">
                                            <input aria-label="{{ __('Upload picture') }}" type="file" class="hidden" accept="image/png,image/jpeg,image/gif,image/webp,image/bmp" @change="uploadBlockImage($event, editingBlock)">
                                            <svg class="w-8 h-8 mx-auto editor-text-muted mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                            </svg>
                                            <span class="text-sm editor-text-muted">{{ __('Upload picture') }}</span>
                                        </label>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-6" class="form-label">{{ __('Link address (optional)') }}</label>
                                    <input maxlength="500" id="bfindex-6" type="url" x-model="editingBlock.url" class="form-input" placeholder="https://example.com">
                                    <p class="text-xs editor-text-muted mt-1">{{ __('Where a tap on the picture leads.') }}</p>
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'youtube'">
                            <div class="space-y-4">
                                <div class="form-group">
                                    <label for="bfindex-7" class="form-label">{{ __('YouTube video URL') }}</label>
                                    <input maxlength="500" id="bfindex-7" type="url" x-model="editingBlock.embed_url" class="form-input" placeholder="https://youtube.com/watch?v=...">
                                    <p class="text-xs editor-text-muted mt-1">{{ __('Paste the address of the YouTube video') }}</p>
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-8" class="form-label">{{ __('Title (optional)') }}</label>
                                    <input maxlength="100" id="bfindex-8" type="text" x-model="editingBlock.title" class="form-input" placeholder="{{ __('My video') }}">
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'video'">
                            <div class="space-y-4">
                                <div class="form-group">
                                    <label for="bfindex-video" class="form-label">{{ __('Video address') }}</label>
                                    <input maxlength="500" id="bfindex-video" type="url" x-model="editingBlock.embed_url" class="form-input" placeholder="https://youtube.com/watch?v=…">
                                    <p class="text-xs editor-text-muted mt-1">{{ __('Paste a YouTube or Vimeo link. The video plays on your page.') }}</p>
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'spacer'">
                            <div class="form-group">
                                <label for="bfindex-spacer" class="form-label">{{ __('Height') }}</label>
                                <select id="bfindex-spacer" :value="editingBlock.settings?.height ?? 'md'" @change="editingBlock.settings = Object.assign({}, editingBlock.settings, { height: $event.target.value })" class="form-input">
                                    <option value="sm">{{ __('Small') }}</option>
                                    <option value="md">{{ __('Medium') }}</option>
                                    <option value="lg">{{ __('Large') }}</option>
                                </select>
                                <p class="text-xs editor-text-muted mt-1">{{ __('Empty space between the blocks above and below.') }}</p>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'divider'">
                            <div class="form-group">
                                <label for="bfindex-divider" class="form-label">{{ __('Style') }}</label>
                                <select id="bfindex-divider" :value="editingBlock.settings?.style ?? 'line'" @change="editingBlock.settings = Object.assign({}, editingBlock.settings, { style: $event.target.value })" class="form-input">
                                    <option value="line">{{ __('Line') }}</option>
                                    <option value="dots">{{ __('Dots') }}</option>
                                    <option value="space">{{ __('Space only') }}</option>
                                </select>
                                <p class="text-xs editor-text-muted mt-1">{{ __('A divider also ends a collection above it.') }}</p>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'spotify'">
                            <div class="space-y-4">
                                <div class="form-group">
                                    <label for="bfindex-9" class="form-label">Spotify URL</label>
                                    <input maxlength="500" id="bfindex-9" type="url" x-model="editingBlock.embed_url" class="form-input" placeholder="https://open.spotify.com/track/...">
                                    <p class="text-xs editor-text-muted mt-1">{{ __('Tracks, albums, playlists and artists all work') }}</p>
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-10" class="form-label">{{ __('Title (optional)') }}</label>
                                    <input maxlength="100" id="bfindex-10" type="text" x-model="editingBlock.title" class="form-input" placeholder="{{ __('My music') }}">
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'soundcloud'">
                            <div class="space-y-4">
                                <div class="form-group">
                                    <label for="bfindex-11" class="form-label">SoundCloud URL</label>
                                    <input maxlength="500" id="bfindex-11" type="url" x-model="editingBlock.embed_url" class="form-input" placeholder="https://soundcloud.com/...">
                                    <p class="text-xs editor-text-muted mt-1">{{ __('Paste any SoundCloud track or profile URL') }}</p>
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-12" class="form-label">{{ __('Title (optional)') }}</label>
                                    <input maxlength="100" id="bfindex-12" type="text" x-model="editingBlock.title" class="form-input" placeholder="{{ __('My track') }}">
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'music'">
                            <div class="space-y-4">
                                <div class="form-group">
                                    <label for="bfindex-music" class="form-label">{{ __('Music URL') }}</label>
                                    <input maxlength="500" id="bfindex-music" type="url" x-model="editingBlock.embed_url" class="form-input" placeholder="https://open.spotify.com/track/...">
                                    <p class="text-xs editor-text-muted mt-1">{{ __('Paste a Spotify, SoundCloud, Apple Music or YouTube Music link') }}</p>
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'code'">
                            <div class="space-y-4">
                                <div class="form-group">
                                    <label for="bfindex-13" class="form-label">{{ __('Block title') }}</label>
                                    <input maxlength="100" id="bfindex-13" type="text" x-model="editingBlock.title" class="form-input" placeholder="{{ __('Code example') }}">
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-14" class="form-label">{{ __('Code') }}</label>
                                    <textarea id="bfindex-14" :value="editingBlock?.html_content ?? ''" @input="editingBlock && (editingBlock.html_content = $event.target.value)" class="form-input form-textarea font-mono text-sm" rows="8" placeholder="console.log(1)" style="min-height: 150px;"></textarea>
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-15" class="form-label">{{ __('Language') }}</label>
                                    <select id="bfindex-15" :value="editingBlock?.content ?? ''" @change="editingBlock && (editingBlock.content = $event.target.value)" class="form-input">
                                        <option value="javascript">JavaScript</option>
                                        <option value="python">Python</option>
                                        <option value="php">PHP</option>
                                        <option value="html">HTML</option>
                                        <option value="css">CSS</option>
                                        <option value="bash">Bash</option>
                                        <option value="json">JSON</option>
                                    </select>
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'map'">
                            <div class="space-y-4">
                                <div class="form-group">
                                    <label for="bfindex-16" class="form-label">{{ __('Place') }}</label>
                                    <input maxlength="100" id="bfindex-16" type="text" x-model="editingBlock.title" class="form-input" placeholder="{{ __('Our office') }}">
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-17" class="form-label">{{ __('Address') }}</label>
                                    <textarea maxlength="500" id="bfindex-17" x-model="editingBlock.map_address" class="form-input form-textarea" rows="2" placeholder="{{ __('Jl. Sudirman 1, Jakarta') }}"></textarea>
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-18" class="form-label">{{ __('Zoom level') }}</label>
                                    <input id="bfindex-18" type="range" x-model="editingBlock.map_zoom" min="10" max="18" class="w-full">
                                    <p class="text-sm editor-text-muted text-center" x-text="$tr('Zoom: :level', { level: editingBlock?.map_zoom || 15 })"></p>
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'countdown'">
                            <div class="space-y-4">
                                <div class="form-group">
                                    <label for="bfindex-19" class="form-label">{{ __('Countdown label') }}</label>
                                    <input maxlength="100" id="bfindex-19" type="text" x-model="editingBlock.countdown_label" class="form-input" placeholder="{{ __('Event starts in') }}">
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-20" class="form-label">{{ __('Target date and time') }}</label>
                                    <input id="bfindex-20" type="datetime-local" :value="toLocalInput(editingBlock.countdown_date)" @input="editingBlock.countdown_date = fromLocalInput($event.target.value)" class="form-input">
                                    <p class="text-xs editor-text-muted mt-1">{{ __('In your time zone. Visitors see the time left until the same moment.') }}</p>
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'form'">
                            <div class="space-y-4">
                                <p class="text-xs editor-text-muted">{{ __('Visitors leave their details on your page. You see them here and can download them as a CSV file. Only what you switch on is asked for.') }}</p>
                                <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                                    <label class="flex items-center gap-2"><input type="checkbox" :checked="editingBlock.settings?.ask_name ?? true" @change="setProductSetting('ask_name', $event.target.checked)"> {{ __('Name') }}</label>
                                    <label class="flex items-center gap-2"><input type="checkbox" :checked="editingBlock.settings?.ask_email ?? true" @change="setProductSetting('ask_email', $event.target.checked)"> {{ __('Email') }}</label>
                                    <label class="flex items-center gap-2"><input type="checkbox" :checked="editingBlock.settings?.ask_phone ?? false" @change="setProductSetting('ask_phone', $event.target.checked)"> {{ __('WhatsApp number') }}</label>
                                </div>
                                <div class="form-group"><label for="bfindex-f1" class="form-label">{{ __('Button text') }}</label><input id="bfindex-f1" type="text" maxlength="40" :value="editingBlock.settings?.button ?? ''" @input="setProductSetting('button', $event.target.value)" class="form-input" placeholder="{{ __('Send') }}"></div>
                                <div class="form-group"><label for="bfindex-f2" class="form-label">{{ __('Thank-you message') }}</label><input id="bfindex-f2" type="text" maxlength="200" :value="editingBlock.settings?.thanks ?? ''" @input="setProductSetting('thanks', $event.target.value)" class="form-input" placeholder="{{ __('Thank you! I will write back soon.') }}"></div>
                                <div class="form-group"><label for="bfindex-f3" class="form-label">{{ __('Consent line') }} <span class="editor-text-muted font-normal">{{ __('(the visitor ticks it)') }}</span></label><input id="bfindex-f3" type="text" maxlength="200" :value="editingBlock.settings?.consent ?? ''" @input="setProductSetting('consent', $event.target.value)" class="form-input" placeholder="{{ __('I agree that you keep these details to get back to me.') }}"></div>
                                <div class="form-group"><label for="bfindex-f4" class="form-label">{{ __('Keep entries for (days)') }}</label><input id="bfindex-f4" type="number" min="1" max="365" :value="editingBlock.settings?.retention_days ?? 90" @input="setProductSetting('retention_days', $event.target.value)" class="form-input"><p class="text-xs editor-text-muted mt-1">{{ __('After this many days entries are deleted automatically. You are responsible for what you do with the details; tell visitors in your footer line.') }}</p></div>
                                <div class="flex items-center justify-between gap-2 p-2 rounded-lg" style="background: var(--editor-input-bg)" x-show="editingBlock.id < 1000000000">
                                    <span class="text-sm">{{ __('Entries') }}: <b x-text="editingBlock.leads_count ?? 0"></b></span>
                                    <span class="flex gap-2">
                                        <a :href="bioEditorUrl('/links/' + editingBlock.id + '/leads.csv')" class="btn btn-secondary text-xs py-1 px-2" x-show="(editingBlock.leads_count ?? 0) > 0">{{ __('Download CSV') }}</a>
                                        <button type="button" class="btn btn-secondary text-xs py-1 px-2" x-show="(editingBlock.leads_count ?? 0) > 0" @click="deleteLeads($event)">{{ __('Delete all') }}</button>
                                    </span>
                                </div>
                                <p class="text-xs text-red-600 dark:text-red-400" x-show="(editingBlock.leads_count ?? 0) >= {{ \Hop\Bio\Http\Controllers\PublicBioController::MAX_LEADS_PER_FORM }}">{{ __('This form is full and takes no new entries. Download the entries, then delete them in the editor.') }}</p>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'rss'">
                            <div class="space-y-4">
                                <div class="form-group"><label for="bfindex-r1" class="form-label">{{ __('Feed address') }}</label><input id="bfindex-r1" type="url" x-model="editingBlock.url" class="form-input" placeholder="https://your-blog.example/feed.xml"><p class="text-xs editor-text-muted mt-1">{{ __('An RSS or Atom address: a blog, a Substack, a Medium user, a podcast. BioHop reads it about once an hour and shows the newest posts; nothing from the feed is stored.') }}</p></div>
                                <div class="form-group"><label for="bfindex-r2" class="form-label">{{ __('How many posts') }}</label><select id="bfindex-r2" :value="editingBlock.settings?.count ?? 5" @change="setProductSetting('count', parseInt($event.target.value, 10))" class="form-input"><template x-for="n in [1,2,3,4,5,6,8,10]" :key="n"><option :value="n" x-text="n"></option></template></select></div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'poll'">
                            <div class="space-y-3" x-init="loadPollResults()">
                                <p class="text-xs editor-text-muted">{{ __('The title above is the question. Visitors vote once, then see the results. One vote per device, so it is a mood check, not an election.') }}</p>
                                <div class="flex items-center justify-between"><label class="form-label mb-0">{{ __('Options') }} <span class="editor-text-muted font-normal">{{ __('(2 to 6)') }}</span></label><button type="button" class="btn btn-secondary text-xs py-1 px-2" @click="addPollOption()" x-show="(editingBlock.settings?.options || []).length < 6">+ {{ __('Add option') }}</button></div>
                                <template x-for="(o, i) in (editingBlock.settings?.options || [])" :key="i">
                                    <div class="flex items-center gap-2">
                                        <input type="text" maxlength="80" :value="o.text ?? ''" @input="setPollOption(i, $event.target.value)" class="form-input text-sm" :placeholder="$tr('Option :number', { number: i + 1 })" :aria-label="$tr('Option :number', { number: i + 1 })">
                                        <span class="text-xs editor-text-muted w-16 text-right shrink-0" x-show="pollResults" x-text="$tr('votes: :count', { count: pollResults?.counts?.[i] ?? 0 })"></span>
                                        <button type="button" class="icon-btn" @click="removePollOption(i)" :aria-label="$tr('Remove option :number', { number: i + 1 })"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
                                    </div>
                                </template>
                                <div class="flex items-center justify-between gap-2 p-2 rounded-lg" style="background: var(--editor-input-bg)" x-show="pollResults">
                                    <span class="text-sm">{{ __('Votes so far') }}: <b x-text="pollResults?.total ?? 0"></b></span>
                                    <button type="button" class="btn btn-secondary text-xs py-1 px-2" x-show="(pollResults?.total ?? 0) > 0" @click="resetPoll($event)">{{ __('Reset votes') }}</button>
                                </div>
                                <p class="text-xs editor-text-muted">{{ __('Changing the number or order of options after people voted mixes up the old votes: reset them first.') }}</p>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'app'">
                            <div class="space-y-4" x-init="appHintCheck(editingBlock.settings?.web || editingBlock.url)">
                                <p class="text-xs editor-text-muted">{{ __('One button, three addresses: iPhone and iPad visitors go to the App Store, Android visitors to Google Play, everyone else (computers) to the website.') }}</p>
                                <div class="form-group"><label for="bfindex-a1" class="form-label">{{ __('App Store address') }}</label><input id="bfindex-a1" type="url" :value="editingBlock.settings?.ios ?? ''" @input="setProductSetting('ios', $event.target.value)" class="form-input" placeholder="https://apps.apple.com/app/…"></div>
                                <div class="form-group"><label for="bfindex-a2" class="form-label">{{ __('Google Play address') }}</label><input id="bfindex-a2" type="url" :value="editingBlock.settings?.android ?? ''" @input="setProductSetting('android', $event.target.value)" class="form-input" placeholder="https://play.google.com/store/apps/details?id=…"></div>
                                <div class="form-group"><label for="bfindex-a3" class="form-label">{{ __('Website (computers and others)') }}</label><input id="bfindex-a3" type="url" :value="editingBlock.settings?.web ?? ''" @input="setProductSetting('web', $event.target.value); appHintCheck($event.target.value)" class="form-input" placeholder="https://your-app.example"><p class="text-xs editor-text-muted mt-1" x-show="appHint" x-text="@js(__('Opens in the :app app on phones; computers and visitors without scripts get this address.')).replace(':app', appHint)"></p></div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'pay' && editingBlock.settings?.pay">
                            <div class="space-y-4" data-pay-form>
                                <div class="form-group">
                                    <label for="bfindex-pay-format" class="form-label">{{ __('Payment method') }}</label>
                                    <select id="bfindex-pay-format" class="form-input" @change="setPayFormat($event.target.value)">
                                        <template x-for="o in payFormatList()" :key="o[0]"><option :value="o[0]" :selected="o[0] === editingBlock.settings.pay.format" x-text="o[1]"></option></template>
                                    </select>
                                </div>
                                <template x-for="f in payDef().fields" :key="editingBlock.settings.pay.format + ':' + f.key">
                                    <div class="form-group">
                                        <label :for="'bfindex-pay-' + f.key" class="form-label" x-text="payT(f.label)"></label>
                                        <template x-if="f.kind === 'currency'">
                                            <select :id="'bfindex-pay-' + f.key" class="form-input" @change="setPayField(f.key, $event.target.value)">
                                                <template x-for="c in payDef().currencies" :key="c"><option :value="c" :selected="c === payField(f.key)" x-text="c"></option></template>
                                            </select>
                                        </template>
                                        <template x-if="f.kind !== 'currency'">
                                            <input :id="'bfindex-pay-' + f.key" type="text" :maxlength="f.max" :inputmode="f.kind === 'tel' ? 'tel' : 'text'" autocomplete="off" spellcheck="false" class="form-input" :class="{ 'font-mono': f.mono }" :value="payField(f.key)" @input="setPayField(f.key, $event.target.value)" :aria-invalid="payError(f.key) ? 'true' : 'false'" :aria-describedby="'bfindex-pay-' + f.key + '-e'">
                                        </template>
                                        <p class="text-xs editor-text-muted mt-1" x-show="f.hint" x-text="payT(f.hint)"></p>
                                        <p :id="'bfindex-pay-' + f.key + '-e'" class="text-xs text-red-600 mt-1" role="alert" x-show="payError(f.key)" x-text="payError(f.key)"></p>
                                    </div>
                                </template>
                                <div class="form-group">
                                    <label for="bfindex-pay-amount" class="form-label">{{ __('Fixed amount (optional)') }} <span class="editor-text-muted font-normal" x-text="'(' + payCurrency() + ')'"></span></label>
                                    <input id="bfindex-pay-amount" type="text" inputmode="decimal" maxlength="24" autocomplete="off" class="form-input" :value="editingBlock.settings.pay.amount ?? ''" @input="setPayTop('amount', $event.target.value)" :aria-invalid="payError('amount') ? 'true' : 'false'" aria-describedby="bfindex-pay-amount-e">
                                    <p id="bfindex-pay-amount-e" class="text-xs text-red-600 mt-1" role="alert" x-show="payError('amount')" x-text="payError('amount')"></p>
                                    <p class="text-xs editor-text-muted mt-1" aria-live="polite" x-show="payRounded()" x-text="payRounded()" data-pay-rounded></p>
                                    <label class="flex items-center gap-2 mt-2 text-sm"><input type="checkbox" :checked="editingBlock.settings.pay.open_amount && !String(editingBlock.settings.pay.amount || '').trim()" :disabled="String(editingBlock.settings.pay.amount || '').trim() !== ''" @change="setPayTop('open_amount', $event.target.checked)"> {{ __('Let visitors type the amount') }}</label>
                                    <p class="text-xs editor-text-muted mt-1">{{ __('Leave both empty and the payer chooses the amount in their own app.') }}</p>
                                </div>
                                <div class="form-group" x-show="payDef().note">
                                    <label for="bfindex-pay-note" class="form-label">{{ __('Short note (optional)') }}</label>
                                    <input id="bfindex-pay-note" type="text" maxlength="140" autocomplete="off" class="form-input" :value="editingBlock.settings.pay.note ?? ''" @input="setPayTop('note', $event.target.value)" :aria-invalid="payError('note') ? 'true' : 'false'" aria-describedby="bfindex-pay-note-e">
                                    <p id="bfindex-pay-note-e" class="text-xs text-red-600 mt-1" role="alert" x-show="payError('note')" x-text="payError('note')"></p>
                                </div>
                                <p class="text-xs editor-text-muted">{{ __('The QR code is drawn in your visitor\'s browser from these details. Nothing is sent to a payment service, and BioHop does not process payments.') }}</p>
                                <p class="text-xs editor-text-muted">{{ __('Scan the code with your own bank or wallet app once before you publish: these formats have not been tested with every app.') }}</p>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'goal'">
                            <div class="space-y-4">
                                <div class="grid grid-cols-3 gap-3">
                                    <div class="form-group"><label for="bfindex-g1" class="form-label">{{ __('So far') }}</label><input id="bfindex-g1" type="number" min="0" step="any" :value="editingBlock.settings?.current ?? ''" @input="setProductSetting('current', $event.target.value)" class="form-input" placeholder="7500000"></div>
                                    <div class="form-group"><label for="bfindex-g2" class="form-label">{{ __('Goal') }}</label><input id="bfindex-g2" type="number" min="0" step="any" :value="editingBlock.settings?.target ?? ''" @input="setProductSetting('target', $event.target.value)" class="form-input" placeholder="10000000"></div>
                                    <div class="form-group"><label for="bfindex-g3" class="form-label">{{ __('Unit') }}</label><input id="bfindex-g3" type="text" maxlength="20" :value="editingBlock.settings?.unit ?? ''" @input="setProductSetting('unit', $event.target.value)" class="form-input" placeholder="IDR"></div>
                                </div>
                                <p class="text-xs editor-text-muted">{{ __('You update “So far” yourself; nothing here takes payments.') }}</p>
                                <div class="form-group"><label for="bfindex-g4" class="form-label">{{ __('Link') }} <span class="editor-text-muted font-normal">{{ __('(optional)') }}</span></label><input id="bfindex-g4" type="url" x-model="editingBlock.url" class="form-input" placeholder="https://… {{ __('where people can help') }}"></div>
                                <div class="form-group"><label for="bfindex-g5" class="form-label">{{ __('Link text') }} <span class="editor-text-muted font-normal">{{ __('(optional)') }}</span></label><input id="bfindex-g5" type="text" maxlength="100" x-model="editingBlock.description" class="form-input" placeholder="{{ __('Support the film') }}"></div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'audio' || editingBlock?.type === 'pdf'">
                            <div class="space-y-3">
                                <input aria-label="{{ __('Upload file') }}" type="file" class="hidden" x-ref="mediaInput" :accept="editingBlock.type === 'audio' ? 'audio/mpeg,audio/mp4,audio/ogg,audio/wav,.mp3,.m4a,.ogg,.wav' : 'application/pdf,.pdf'" @change="uploadBlockMedia($event)">
                                <button type="button" class="btn btn-secondary text-sm py-2 w-full" @click="$refs.mediaInput.click()" x-text="editingBlock.content ? $tr('Replace file') : (editingBlock.type === 'audio' ? $tr('Upload audio clip') : $tr('Upload PDF'))"></button>
                                <p class="text-xs editor-text-muted" x-text="editingBlock.type === 'audio' ? @js(__('MP3, M4A, OGG or WAV, up to :size MB. It never plays by itself.', ['size' => \Hop\Bio\Support\UploadLimits::mb('audio')])) : @js(__('A PDF up to :size MB (menu, price list, catalogue). It opens in a new tab.', ['size' => \Hop\Bio\Support\UploadLimits::mb('pdf')]))"></p>
                                <audio controls preload="none" class="w-full" :src="editingBlock.content" x-show="editingBlock.type === 'audio' && editingBlock.content"></audio>
                                <p class="text-xs" x-show="editingBlock.type === 'pdf' && editingBlock.content"><a :href="editingBlock.content" target="_blank" rel="noopener" class="underline">{{ __('Open the uploaded PDF') }}</a></p>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'carousel'">
                            <div class="space-y-3">
                                <input aria-label="{{ __('Upload pictures') }}" type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/bmp" multiple class="hidden" x-ref="carouselInput" @change="uploadCarouselImage($event)">
                                <button type="button" class="btn btn-secondary text-sm py-2 w-full" @click="$refs.carouselInput.click()" x-show="(editingBlock.settings?.images || []).length < 10">+ {{ __('Add pictures (up to 10)') }}</button>
                                @if (\Hop\Bio\Support\PixelHopMedia::enabled())
                                <button type="button" class="btn btn-secondary text-sm py-2 w-full" x-show="pixelhopAvailable() && (editingBlock.settings?.images || []).length < 10" @click="openPixelHop('carousel')">{{ __('Choose from PixelHop') }}</button>
                                @endif
                                <div class="space-y-2">
                                    <template x-for="(img, i) in (editingBlock.settings?.images || [])" :key="i">
                                        <div class="flex items-center gap-2">
                                            <img :src="pageImageUrl(img.url)" alt="" class="w-14 h-14 rounded-lg object-cover shrink-0">
                                            <input type="text" maxlength="100" :value="img.caption ?? ''" @input="setCarouselCaption(i, $event.target.value)" class="form-input text-sm" placeholder="{{ __('Caption (also the picture\'s description)') }}" :aria-label="$tr('Caption :number', { number: i + 1 })">
                                            <button type="button" class="icon-btn" @click="removeCarouselImage(i)" :aria-label="$tr('Remove picture :number', { number: i + 1 })"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock && retiredTypes.includes(editingBlock.type)">
                            <div class="space-y-2">
                                <p class="text-sm editor-text">{{ __('This block type has been retired. It no longer appears on your page.') }}</p>
                                <p class="text-xs editor-text-muted">{{ __('You can delete it from the list of blocks.') }}</p>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'product'">
                            <div class="space-y-4">
                                <div class="form-group">
                                    <label for="bfindex-p1" class="form-label">{{ __('Product name') }}</label>
                                    <input maxlength="100" id="bfindex-p1" type="text" x-model="editingBlock.title" class="form-input" placeholder="{{ __('Linen shirt') }}">
                                </div>
                                <div class="grid grid-cols-3 gap-3">
                                    <div class="form-group col-span-2">
                                        <label for="bfindex-p2" class="form-label">{{ __('Price') }}</label>
                                        <input id="bfindex-p2" type="number" min="0" step="0.01" inputmode="decimal" :value="editingBlock.settings?.price ?? ''" @input="editingBlock.settings = Object.assign({}, editingBlock.settings, { price: $event.target.value })" class="form-input" placeholder="120000">
                                    </div>
                                    <div class="form-group">
                                        <label for="bfindex-p3" class="form-label">{{ __('Currency') }}</label>
                                        <select id="bfindex-p3" :value="editingBlock.settings?.currency ?? 'IDR'" @change="editingBlock.settings = Object.assign({}, editingBlock.settings, { currency: $event.target.value })" class="form-input">
                                            <template x-for="c in ['IDR','USD','EUR','GBP','JPY','SGD','MYR','AUD','BRL','CNY','KRW','INR']" :key="c"><option :value="c" x-text="c"></option></template>
                                        </select>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div class="form-group">
                                        <label for="bfindex-p6" class="form-label">{{ __('Was price') }} <span class="editor-text-muted font-normal">{{ __('(optional)') }}</span></label>
                                        <input id="bfindex-p6" type="number" min="0" step="0.01" inputmode="decimal" :value="editingBlock.settings?.compare_price ?? ''" @input="setProductSetting('compare_price', $event.target.value)" class="form-input" placeholder="150000">
                                        <p class="text-xs editor-text-muted mt-1">{{ __('Shown struck through next to the price.') }}</p>
                                    </div>
                                    <div class="form-group">
                                        <label for="bfindex-p7" class="form-label">{{ __('Stock') }} <span class="editor-text-muted font-normal">{{ __('(optional)') }}</span></label>
                                        <input id="bfindex-p7" type="number" min="0" step="1" inputmode="numeric" :value="editingBlock.settings?.stock ?? ''" @input="setProductSetting('stock', $event.target.value)" class="form-input" placeholder="{{ __('Leave empty if unlimited') }}">
                                        <p class="text-xs editor-text-muted mt-1">{{ __('0 shows "Sold out"; 1–5 shows "Only n left".') }}</p>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <div class="flex items-center justify-between">
                                        <label class="form-label mb-0">{{ __('Variants') }} <span class="editor-text-muted font-normal">{{ __('(sizes, colours…)') }}</span></label>
                                        <button type="button" class="btn btn-secondary text-xs py-1 px-2" @click="addVariant()" x-show="(editingBlock.settings?.variants || []).length < 20">{{ __('+ Add variant') }}</button>
                                    </div>
                                    <p class="text-xs editor-text-muted mt-1" x-show="!(editingBlock.settings?.variants || []).length">{{ __("Each variant can have its own price, stock and buy address. Without them the product's own are used.") }}</p>
                                    <div class="mt-2 space-y-2">
                                        <template x-for="(v, i) in (editingBlock.settings?.variants || [])" :key="i">
                                            <div class="be-variant">
                                                <input type="text" maxlength="40" :value="v.name" @input="setVariant(i, 'name', $event.target.value)" class="form-input" placeholder="{{ __('Size M') }}" :aria-label="@js(__('Variant :n name')).replace(':n', i + 1)">
                                                <input type="number" min="0" step="0.01" inputmode="decimal" :value="v.price ?? ''" @input="setVariant(i, 'price', $event.target.value)" class="form-input" placeholder="{{ __('Price') }}" :aria-label="@js(__('Variant :n price')).replace(':n', i + 1)">
                                                <input type="number" min="0" step="1" inputmode="numeric" :value="v.stock ?? ''" @input="setVariant(i, 'stock', $event.target.value)" class="form-input" placeholder="{{ __('Stock') }}" :aria-label="@js(__('Variant :n stock')).replace(':n', i + 1)">
                                                <input type="url" :value="v.url ?? ''" @input="setVariant(i, 'url', $event.target.value)" class="form-input" placeholder="https://…" :aria-label="@js(__('Variant :n address')).replace(':n', i + 1)">
                                                <button type="button" class="icon-btn" @click="removeVariant(i)" :aria-label="@js(__('Remove variant :n')).replace(':n', i + 1)" title="{{ __('Remove') }}"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-p4" class="form-label">{{ __('Where to buy (address)') }}</label>
                                    <input id="bfindex-p4" type="url" x-model="editingBlock.url" class="form-input" placeholder="https://your-shop.com/linen-shirt">
                                    <p class="text-xs editor-text-muted mt-1">{{ __('Your own shop, a marketplace listing or an affiliate link. Visitors open it in a new tab.') }}</p>
                                    <div class="mt-2 flex flex-wrap items-center gap-2">
                                        <button type="button" class="btn btn-secondary text-xs py-1 px-2" :disabled="productFetch.busy || !/^https?:\/\//i.test(editingBlock.url || '')" @click="fillProductFromAddress()" x-text="productFetch.busy ? @js(__('Reading the page…')) : @js(__('Fill the details from this address'))"></button>
                                        <span class="text-xs" :class="productFetch.ok ? 'text-emerald-600' : 'editor-text-muted'" x-show="productFetch.message" x-text="productFetch.message" role="status"></span>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-p5" class="form-label">{{ __('Short description') }}</label>
                                    <input maxlength="500" id="bfindex-p5" type="text" x-model="editingBlock.description" class="form-input" placeholder="{{ __('Organic linen, three colors') }}">
                                </div>
                                <div class="form-group" x-show="editingBlock?.thumbnail_url">
                                    <label class="form-label">{{ __('Picture') }}</label>
                                    <div class="relative w-full h-40 rounded-lg overflow-hidden" style="background: var(--editor-input-bg);">
                                        <img :src="editingBlock?.thumbnail_url" class="w-full h-full object-cover">
                                        <button aria-label="{{ __('Remove picture') }}" type="button" @click="editingBlock.thumbnail_url = ''; editingBlock.content = ''" class="absolute top-2 right-2 p-1.5 bg-red-600 hover:bg-red-700 rounded-full text-white">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    </div>
                                </div>
                                <label class="block p-4 border-2 border-dashed border-(--editor-border) hover:border-indigo-500 rounded-lg cursor-pointer transition-colors text-center">
                                    <input aria-label="{{ __('Upload product picture') }}" type="file" class="hidden" accept="image/png,image/jpeg,image/gif,image/webp,image/bmp" @change="uploadBlockImage($event, editingBlock)">
                                    <span class="text-sm editor-text-muted">{{ __('Upload a picture (square looks best)') }}</span>
                                </label>
                                @if (\Hop\Bio\Support\PixelHopMedia::enabled())
                                <button type="button" x-show="pixelhopAvailable()" @click="openPixelHop('product')" class="btn btn-secondary w-full text-sm py-2">{{ __('Choose from PixelHop') }}</button>
                                @endif
                                <label class="flex items-center gap-2 text-sm">
                                    <input type="checkbox" :checked="!!editingBlock.settings?.sold_out" @change="editingBlock.settings = Object.assign({}, editingBlock.settings, { sold_out: $event.target.checked })"> {{ __('Sold out') }}
                                </label>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'collection'">
                            <div class="space-y-4">
                                <div class="form-group">
                                    <label for="bfindex-c1" class="form-label">{{ __('Collection name') }}</label>
                                    <input maxlength="100" id="bfindex-c1" type="text" x-model="editingBlock.title" class="form-input" placeholder="{{ __('New arrivals') }}">
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-c2" class="form-label">{{ __('Layout') }}</label>
                                    <select id="bfindex-c2" :value="editingBlock.settings?.layout ?? 'stack'" @change="editingBlock.settings = Object.assign({}, editingBlock.settings, { layout: $event.target.value })" class="form-input">
                                        <option value="stack">{{ __('Stacked (one per row)') }}</option>
                                        <option value="grid">{{ __('Grid (two per row)') }}</option>
                                    </select>
                                </div>
                                <p class="text-xs editor-text-muted">{{ __('The blocks right below this one belong to it, up to the next collection or divider: in the list they are indented, and a dashed "End of" line marks where the group stops. In a grid, link buttons sit two per row; pictures, carousels, text, forms and videos take a whole row. Products under it are grouped on the Shop tab.') }}</p>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'header'">
                            <div class="space-y-4">
                                <div class="form-group">
                                    <label for="bfindex-21" class="form-label">{{ __('Heading text') }}</label>
                                    <input maxlength="100" id="bfindex-21" type="text" x-model="editingBlock.title" class="form-input" placeholder="{{ __('Section title') }}">
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'vcard'">
                            <div class="space-y-4">
                                <div class="form-group">
                                    <label for="bfindex-22" class="form-label">{{ __('Full name') }}</label>
                                    <input maxlength="100" id="bfindex-22" type="text" x-model="editingBlock.vcard_name" class="form-input" placeholder="John Doe">
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-23" class="form-label">{{ __('Phone number') }}</label>
                                    <input maxlength="30" id="bfindex-23" type="tel" x-model="editingBlock.vcard_phone" class="form-input" placeholder="+1 234 567 8900">
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-24" class="form-label">Email</label>
                                    <input maxlength="100" id="bfindex-24" type="email" x-model="editingBlock.vcard_email" class="form-input" placeholder="john@example.com">
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-25" class="form-label">{{ __('Company (optional)') }}</label>
                                    <input maxlength="100" id="bfindex-25" type="text" x-model="editingBlock.vcard_company" class="form-input" placeholder="{{ __('Company name') }}">
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'faq'">
                            <div class="space-y-3" data-faq-form>
                                <p class="text-xs editor-text-muted">{{ __('Each question opens to its answer when a visitor taps it. The title above is optional.') }}</p>
                                <template x-for="(item, i) in (editingBlock.faq_items || [])" :key="'faq' + i">
                                    <div class="be-faq-item">
                                        <div class="be-faq-head">
                                            <span class="text-xs font-semibold editor-text-muted tabular-nums" x-text="(i + 1) + '.'"></span>
                                            <button type="button" class="block-action-btn delete" @click="removeFaqItem(i)" :aria-label="@js(__('Remove question')) + ' ' + (i + 1)" :title="@js(__('Remove question'))">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                            </button>
                                        </div>
                                        <input type="text" maxlength="500" class="form-input" :value="item.question ?? ''" @input="setFaqItem(i, 'question', $event.target.value)" :aria-label="@js(__('Question')) + ' ' + (i + 1)" placeholder="{{ __('Question') }}" autocomplete="off">
                                        <textarea maxlength="2000" rows="3" class="form-input form-textarea" :value="item.answer ?? ''" @input="setFaqItem(i, 'answer', $event.target.value)" :aria-label="@js(__('Answer')) + ' ' + (i + 1)" placeholder="{{ __('Answer') }}"></textarea>
                                    </div>
                                </template>
                                <button type="button" class="btn btn-secondary text-sm py-2 w-full" @click="addFaqItem()" x-show="(editingBlock.faq_items || []).length < 20">+ {{ __('Add question') }}</button>
                                <p class="text-xs editor-text-muted" x-show="(editingBlock.faq_items || []).length >= 20">{{ __('A FAQ block holds up to 20 questions.') }}</p>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'html'">
                            <div class="space-y-4">
                                <div class="form-group">
                                    <label for="bfindex-26" class="form-label">{{ __('Block title (optional)') }}</label>
                                    <input maxlength="100" id="bfindex-26" type="text" x-model="editingBlock.title" class="form-input" placeholder="{{ __('Custom HTML') }}">
                                </div>
                                <div class="form-group">
                                    <label for="bfindex-27" class="form-label">{{ __('HTML code') }}</label>
                                    <textarea id="bfindex-27" :value="editingBlock?.html_content ?? ''" @input="editingBlock && (editingBlock.html_content = $event.target.value)" class="form-input form-textarea font-mono text-sm" rows="8" placeholder="<div>…</div>" style="min-height: 150px;"></textarea>
                                    <p class="text-xs editor-text-muted mt-1">⚠️ {{ __('Only use HTML you trust. Scripts are removed.') }}</p>
                                </div>
                            </div>
                        </template>
                        </div>
                        <template x-if="editingBlock?.type === 'link'">
                            <div x-show="blockTab === 'look'" class="space-y-4">
                                <div class="form-group" x-data="{ showButtonStyle: true }">
                                    <button type="button" @click="showButtonStyle = !showButtonStyle" 
                                            data-tile class="w-full flex items-center justify-between p-3 option-btn rounded-lg transition-colors">
                                        <div class="flex items-center gap-3">
                                            <div class="w-10 h-10 rounded-lg flex items-center justify-center border-2"
                                                 :style="{
                                                     backgroundColor: isBlockAutoStyle(editingBlock) ? getEffectiveButtonBg() : (editingBlock?.btn_bg_color || getEffectiveButtonBg()),
                                                     borderColor: editingBlock?.btn_border_color || 'transparent'
                                                 }">
                                                <svg class="w-5 h-5" :style="{ color: isBlockAutoStyle(editingBlock) ? getEffectiveButtonText() : (editingBlock?.btn_text_color || getEffectiveButtonText()) }" fill="currentColor" viewBox="0 0 24 24">
                                                    <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/>
                                                </svg>
                                            </div>
                                            <div class="text-left">
                                                <div class="text-sm font-medium editor-text">{{ __('Button style') }}</div>
                                                <div class="text-xs editor-text-muted" x-text="isBlockAutoStyle(editingBlock) ? $tr('Auto (follows the theme)') : $tr('Custom style')"></div>
                                            </div>
                                        </div>
                                        <svg class="w-5 h-5 editor-text-muted transition-transform" :class="{ 'rotate-180': showButtonStyle }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                        </svg>
                                    </button>
                                    <div x-show="showButtonStyle" x-collapse class="mt-3 space-y-3 p-3 editor-card-bg rounded-lg" style="border: 1px solid var(--editor-border);">
                                        <div class="form-group">
                                            <label class="form-label text-xs">{{ __('Preview') }}</label>
                                            <div class="flex justify-center p-4 rounded-lg" style="background: var(--editor-bg);">
                                                <div class="px-6 py-3 rounded-lg font-semibold text-center min-w-[200px] flex items-center justify-center gap-2 transition-all"
                                                     :style="{
                                                         backgroundColor: isBlockAutoStyle(editingBlock) ? getEffectiveButtonBg() : (editingBlock?.btn_bg_color || getEffectiveButtonBg()),
                                                         color: isBlockAutoStyle(editingBlock) ? getEffectiveButtonText() : (editingBlock?.btn_text_color || getEffectiveButtonText()),
                                                         border: isBlockAutoStyle(editingBlock) ? 'none' : (editingBlock?.btn_border_color ? '1px solid ' + editingBlock?.btn_border_color : 'none')
                                                     }">
                                                    <template x-if="editingBlock?.brand || editingBlock?.custom_icon">
                                                        <img :src="editingBlock?.custom_icon || getPlatformIcon(editingBlock?.brand)" 
                                                             class="w-5 h-5" 
                                                             :style="{ filter: isBlockAutoStyle(editingBlock) ? getAutoIconFilter() : (editingBlock?.btn_icon_invert == true ? 'brightness(0) invert(1)' : 'none') }">
                                                    </template>
                                                    <span x-text="editingBlock?.title || $tr('Button preview')"></span>
                                                </div>
                                            </div>
                                        </div>
                                        <!-- Auto Style Checkbox -->
                                        <div class="flex items-center justify-between py-2 px-3 rounded-lg" style="background: var(--editor-bg);">
                                            <div class="flex items-center gap-3">
                                                <label class="flex items-center gap-2 cursor-pointer">
                                                    <input type="checkbox" 
                                                           :checked="isBlockAutoStyle(editingBlock)"
                                                           @change="toggleBlockAutoStyle(editingBlock, $event.target.checked)"
                                                           class="w-4 h-4 rounded-sm border-gray-600 text-indigo-500 focus:ring-indigo-500 focus:ring-offset-0">
                                                    <span class="text-sm font-medium editor-text">{{ __('Auto (follows the theme)') }}</span>
                                                </label>
                                            </div>
                                            <span class="text-xs editor-text-muted">{{ __('Switch off to choose the colors yourself') }}</span>
                                        </div>
                                        <!-- Manual Style Options - only shown when Auto is OFF -->
                                        <template x-if="!isBlockAutoStyle(editingBlock)">
                                            <div class="space-y-3">
                                                <div class="grid grid-cols-2 gap-3">
                                                    <div>
                                                        <label for="bfindex-3" class="form-label text-xs">{{ __('Background') }}</label>
                                                        <div class="flex items-center gap-2">
                                                            <input id="bfindex-3" type="color" x-model="editingBlock.btn_bg_color" 
                                                                   :value="editingBlock.btn_bg_color || getEffectiveButtonBg()"
                                                                   class="w-10 h-10 rounded-sm cursor-pointer border-0 bg-transparent"
                                                                   @input="markBlockDirty(editingBlock.id)">
                                                            <input maxlength="30" aria-label="{{ __('Button background') }}" type="text" x-model="editingBlock.btn_bg_color" 
                                                                   class="form-input text-xs font-mono flex-1" 
                                                                   :placeholder="getEffectiveButtonBg()"
                                                                   @change="markBlockDirty(editingBlock.id)">
                                                        </div>
                                                    </div>
                                                    <div>
                                                        <div class="flex items-center gap-2 mb-1">
                                                            <label class="form-label text-xs mb-0">{{ __('Text color') }}</label>
                                                            <button type="button" 
                                                                    @click="editingBlock.btn_text_color = getContrastColor(editingBlock.btn_bg_color || getEffectiveButtonBg()); markBlockDirty(editingBlock.id)"
                                                                    class="text-[10px] px-1.5 py-0.5 rounded-sm bg-blue-500/20 text-blue-400 hover:bg-blue-500/30 transition-colors"
                                                                    title="{{ __('Auto-detect best text color') }}">
                                                                {{ __('Auto') }}
                                                            </button>
                                                        </div>
                                                        <div class="flex items-center gap-2">
                                                            <input aria-label="{{ __('Button text color') }}" type="color" x-model="editingBlock.btn_text_color" 
                                                                   :value="editingBlock.btn_text_color || getEffectiveButtonText()"
                                                                   class="w-10 h-10 rounded-sm cursor-pointer border-0 bg-transparent">
                                                            <input maxlength="30" aria-label="{{ __('Button text color') }}" type="text" x-model="editingBlock.btn_text_color" 
                                                                   class="form-input text-xs font-mono flex-1" 
                                                                   :placeholder="getEffectiveButtonText()">
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="grid grid-cols-2 gap-3">
                                                    <div>
                                                        <label for="bfindex-4" class="form-label text-xs">{{ __('Border color') }}</label>
                                                        <div class="flex items-center gap-2">
                                                            <input id="bfindex-4" type="color" x-model="editingBlock.btn_border_color" 
                                                                   :value="editingBlock.btn_border_color || '#ffffff'"
                                                                   class="w-10 h-10 rounded-sm cursor-pointer border-0 bg-transparent">
                                                            <input maxlength="30" aria-label="{{ __('Border color') }}" type="text" x-model="editingBlock.btn_border_color" 
                                                                   class="form-input text-xs font-mono flex-1" placeholder="{{ __('None') }}">
                                                        </div>
                                                    </div>
                                                    <div>
                                                        <label class="form-label text-xs">{{ __('Icon style') }}</label>
                                                        <label class="toggle-switch mt-2">
                                                            <input type="checkbox" x-model="editingBlock.btn_icon_invert" aria-label="{{ __('White icon') }}">
                                                            <span class="toggle-slider"></span>
                                                        </label>
                                                        <span class="text-xs editor-text-muted ml-2">{{ __('White icon') }}</span>
                                                    </div>
                                                </div>
                                                <div class="flex justify-end pt-2 border-t border-(--editor-border)">
                                                    <button type="button" @click="resetBlockToTheme(editingBlock)" 
                                                            class="text-xs text-indigo-400 hover:text-indigo-300 flex items-center gap-1">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                                        </svg>
                                                        {{ __('Back to the theme’s style') }}
                                                    </button>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </template>
                        <!-- Animation Settings - Only for link type blocks -->
                        <template x-if="editingBlock && !['divider', 'spacer'].includes(editingBlock.type)">
                            <div x-show="blockTab === 'schedule'" class="p-3 rounded-lg space-y-3" style="background: var(--editor-card-bg)">
                                <div class="flex items-center gap-2">
                                    <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    <span class="text-sm font-medium editor-text">{{ __('Schedule') }}</span>
                                    <span class="text-xs editor-text-muted" x-text="scheduleState(editingBlock) === 'scheduled' ? '· ' + $tr('not live yet') : (scheduleState(editingBlock) === 'expired' ? '· ' + $tr('expired') : '')"></span>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label for="bfindex-s1" class="form-label text-xs mb-1">{{ __('Goes live') }}</label>
                                        <input id="bfindex-s1" type="datetime-local" :value="toLocalInput(editingBlock.publish_at)" @input="editingBlock.publish_at = fromLocalInput($event.target.value)" class="form-input text-xs">
                                    </div>
                                    <div>
                                        <label for="bfindex-s2" class="form-label text-xs mb-1">{{ __('Ends') }}</label>
                                        <input id="bfindex-s2" type="datetime-local" :value="toLocalInput(editingBlock.expire_at)" @input="editingBlock.expire_at = fromLocalInput($event.target.value)" class="form-input text-xs">
                                    </div>
                                </div>
                                <p class="text-[10px] editor-text-muted">{{ __('Leave both empty to show it always. Times are in your time zone; outside the window the block is hidden from the page and its address stops working.') }}</p>
                            </div>
                        </template>
                        <template x-if="editingBlock && ['link', 'product', 'app'].includes(editingBlock.type)">
                            <div x-show="blockTab === 'advanced'" class="p-3 rounded-lg space-y-3" style="background: var(--editor-card-bg)">
                                <div x-show="['link', 'product', 'app'].includes(editingBlock.type)">
                                    <label for="bfindex-s3" class="form-label text-xs mb-1">PIN <span class="editor-text-muted font-normal">{{ __('(optional, 4–8 digits)') }}</span></label>
                                    <input id="bfindex-s3" type="text" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" :value="editingBlock.settings?.pin ?? ''" @input="setProductSetting('pin', $event.target.value.replace(/\D/g, ''))" class="form-input text-xs" placeholder="e.g. 2468" autocomplete="off">
                                    <p class="text-[10px] editor-text-muted mt-1">{{ __('Visitors enter it once before the address opens. Share the PIN yourself (a story, a newsletter).') }}</p>
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'link'">
                            <div x-show="blockTab === 'advanced'" class="p-3 rounded-lg space-y-3" style="background: var(--editor-card-bg)">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4M16 17H4m0 0l4 4m-4-4l4-4"/></svg>
                                        <span class="text-sm font-medium editor-text">{{ __('Send some visitors elsewhere') }}</span>
                                    </div>
                                    <button type="button" class="btn btn-secondary text-xs py-1 px-2" @click="addRule()" x-show="(editingBlock.settings?.rules || []).length < 10">+ {{ __('Add rule') }}</button>
                                </div>
                                <p class="text-[10px] editor-text-muted" x-show="!(editingBlock.settings?.rules || []).length">{{ __('Rules are checked top to bottom, the first that fits wins; everyone else goes to the address above. Match by country, phone or computer, iPhone or Android, and the hours of the day.') }}</p>
                                <template x-for="(r, i) in (editingBlock.settings?.rules || [])" :key="i">
                                    <div class="be-rule">
                                        <input type="text" maxlength="60" :value="r.country ?? ''" @input="setRule(i, 'country', $event.target.value)" class="form-input text-xs" placeholder="{{ __('Countries: ID, SG') }}" :aria-label="$tr('Rule :number, countries', { number: i + 1 })">
                                        <select :value="r.device || 'any'" @change="setRule(i, 'device', $event.target.value)" class="form-input text-xs" :aria-label="$tr('Rule :number, device', { number: i + 1 })"><option value="any">{{ __('Any device') }}</option><option value="mobile">{{ __('Phone') }}</option><option value="tablet">{{ __('Tablet') }}</option><option value="desktop">{{ __('Computer') }}</option></select>
                                        <select :value="r.os || 'any'" @change="setRule(i, 'os', $event.target.value)" class="form-input text-xs" :aria-label="$tr('Rule :number, system', { number: i + 1 })"><option value="any">{{ __('Any system') }}</option><option value="ios">iPhone / iPad</option><option value="android">Android</option></select>
                                        <div class="flex items-center gap-1 text-xs"><input type="number" min="0" max="23" :value="r.from ?? ''" @input="setRule(i, 'from', $event.target.value)" class="form-input text-xs" placeholder="{{ __('From (hour)') }}" :aria-label="$tr('Rule :number, from hour', { number: i + 1 })"><span>–</span><input type="number" min="0" max="23" :value="r.to ?? ''" @input="setRule(i, 'to', $event.target.value)" class="form-input text-xs" placeholder="{{ __('To (hour)') }}" :aria-label="$tr('Rule :number, to hour', { number: i + 1 })"></div>
                                        <input type="url" :value="r.url ?? ''" @input="setRule(i, 'url', $event.target.value)" class="form-input text-xs be-rule-url" placeholder="https://… {{ __('go here instead') }}" :aria-label="$tr('Rule :number, address', { number: i + 1 })">
                                        <button type="button" class="icon-btn" @click="removeRule(i)" :aria-label="$tr('Remove rule :number', { number: i + 1 })"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
                                    </div>
                                </template>
                                <div x-show="ruleHours()" x-cloak>
                                    <label for="bfindex-tz" class="form-label text-xs mb-1">{{ __('Time zone of the hours') }}</label>
                                    <select id="bfindex-tz" class="form-input text-xs" @change="setProductSetting('rules_timezone', $event.target.value)" aria-describedby="bfindex-tz-old">
                                        <template x-for="z in ruleZones()" :key="z"><option :value="z" :selected="z === ruleZone()" x-text="z.replaceAll('_', ' ')"></option></template>
                                    </select>
                                    <p id="bfindex-tz-old" class="text-[10px] editor-text-muted mt-1" x-show="!editingBlock.settings?.rules_timezone">{{ __('These hours have always run in the time zone shown here. If you meant your own time, pick your time zone.') }}</p>
                                </div>
                            </div>
                        </template>
                        <template x-if="editingBlock?.type === 'link'">
                            <div x-show="blockTab === 'look'" class="p-3 rounded-lg space-y-4" style="background: var(--editor-card-bg)">
                                <div class="flex items-center gap-2 mb-2">
                                    <svg class="w-4 h-4 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/>
                                    </svg>
                                    <span class="text-sm font-medium editor-text">{{ __('Animations') }}</span>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label for="bfindex-28" class="form-label text-xs mb-1">{{ __('Entrance animation') }}</label>
                                        <select id="bfindex-28" x-model="editingBlock.entrance_animation" class="form-input text-xs">
                                            <option value="none">{{ __('None') }}</option>
                                            <option value="fade">{{ __('Fade in') }}</option>
                                            <option value="slide-up">{{ __('Slide up') }}</option>
                                            <option value="slide-down">{{ __('Slide down') }}</option>
                                            <option value="pop">{{ __('Pop') }}</option>
                                            <option value="bounce">{{ __('Bounce') }}</option>
                                            <option value="flip">{{ __('Flip') }}</option>
                                            <option value="stagger">{{ __('Stagger') }}</option>
                                        </select>
                                        <p class="text-[10px] editor-text-muted mt-1">{{ __('Plays once when the block appears') }}</p>
                                    </div>
                                    <div>
                                        <label for="bfindex-29" class="form-label text-xs mb-1">{{ __('Attention animation') }}</label>
                                        <select id="bfindex-29" x-model="editingBlock.attention_animation" class="form-input text-xs">
                                            <option value="none">{{ __('None') }}</option>
                                            <option value="pulse">{{ __('Pulse') }}</option>
                                            <option value="bounce">{{ __('Bounce') }}</option>
                                            <option value="shake">{{ __('Shake') }}</option>
                                            <option value="wiggle">{{ __('Wiggle') }}</option>
                                            <option value="glow">{{ __('Glow') }}</option>
                                            <option value="heartbeat">{{ __('Heartbeat') }}</option>
                                        </select>
                                        <p class="text-[10px] editor-text-muted mt-1">{{ __('Repeats all the time') }}</p>
                                    </div>
                                </div>
                            </div>
                        </template>
                        <div class="flex items-center justify-between p-3 rounded-lg" style="background: var(--editor-card-bg)">
                            <div>
                                <div class="text-sm font-medium editor-text">{{ __('Active') }}</div>
                                <div class="text-xs editor-text-muted">{{ __('Show this block on your page') }}</div>
                                <p x-show="heldReason(editingBlock)" x-cloak class="be-held" x-text="heldReason(editingBlock)"></p>
                            </div>
                            <label class="toggle-switch shrink-0" :class="{ 'is-locked': heldReason(editingBlock) }">
                                <input type="checkbox" x-model="editingBlock.is_active" :disabled="!!heldReason(editingBlock)" aria-label="{{ __('Show this block on your page') }}">
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                    </div>
                </template>
            </div>
            <div class="modal-footer">
                <button @click="closeBlockEditor()" class="btn btn-secondary">{{ __('Cancel') }}</button>
                <button @click="saveEditingBlock()" 
                        :disabled="!isBlockValid"
                        :class="{ 'opacity-50 cursor-not-allowed': !isBlockValid }"
                        class="btn btn-primary">{{ __('Save changes') }}</button>
            </div>
        </div>
    </div>
    </template>
    <template x-if="showDiscardModal">
    <div class="modal-overlay" style="z-index: 9999;">
        <div class="modal-content" x-modal="showDiscardModal" data-modal-close="cancelDiscard()" style="max-width: 400px;" @click.stop>
            <div class="p-6 text-center">
                <div class="w-16 h-16 mx-auto mb-4 bg-amber-500/20 rounded-full flex items-center justify-center">
                    <svg class="w-8 h-8 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </div>
                <h3 class="text-lg font-semibold editor-text mb-2">{{ __('Discard your changes?') }}</h3>
                <p class="editor-text-muted mb-6">{{ __('You have changes that are not saved. If you leave now, they are lost.') }}</p>
                <div class="flex gap-3">
                    <button @click="cancelDiscard()" class="flex-1 px-4 py-2.5 btn-secondary font-medium rounded-lg transition-colors">
                        {{ __('Cancel') }}
                    </button>
                    <button @click="confirmDiscard()" class="flex-1 px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white font-medium rounded-lg transition-colors">
                        {{ __('Discard changes') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
    </template>
    {{-- Shown once, right after a page is created (wizard, plain form, import): new pages are not on Google until the owner says so. --}}
    <template x-if="indexingNotice">
    <div class="modal-overlay" style="z-index: 9998;" @click.self="indexingNotice = false">
        <div class="modal-content" x-modal="indexingNotice" data-modal-close="indexingNotice = false" style="max-width: 440px;" @click.stop>
            <div class="p-6">
                <h3 class="text-lg font-semibold editor-text mb-2">{{ __('Your page is not on Google yet') }}</h3>
                <p class="editor-text-muted mb-5" x-show="!indexingLocked()">{{ __('New bio pages are not listed by Google by default. To turn it on, go to Settings, then Search & sharing, and switch on "Search engine indexing".') }}</p>
                <p class="editor-text-muted mb-5" x-show="indexingLocked()" x-cloak>{{ __('Pages with adult or sensitive content are not offered to search engines.') }}</p>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" @click="indexingNotice = false" class="btn btn-secondary">{{ __('Got it') }}</button>
                    <button type="button" x-show="!indexingLocked()" @click="openIndexingSettings()" class="btn btn-primary">{{ __('Open SEO settings') }}</button>
                </div>
            </div>
        </div>
    </div>
    </template>
    <template x-if="paletteOpen">
        <div class="be-palette-overlay" @click.self="closePalette()">
            <div class="be-palette" role="dialog" aria-modal="true" aria-label="{{ __('Command palette') }}">
                <input x-ref="paletteInput" type="text" x-model="paletteQuery" @input="paletteIndex = 0" @keydown="paletteKey($event)" placeholder="{{ __('Type a command: add WhatsApp, open Design, copy link…') }}" aria-label="{{ __('Search commands') }}" autocomplete="off" role="combobox" aria-expanded="true" aria-controls="palette-list" :aria-activedescendant="'palette-' + paletteIndex">
                <ul id="palette-list" role="listbox">
                    <template x-for="(c, i) in paletteResults()" :key="c.group + c.label">
                        <li :id="'palette-' + i" role="option" :aria-selected="i === paletteIndex" :class="{ 'is-on': i === paletteIndex }" @mouseenter="paletteIndex = i" @click="runPalette(c)">
                            <span><b x-text="c.label"></b><small x-show="c.hint" x-text="c.hint"></small></span>
                            <em x-text="c.group"></em>
                        </li>
                    </template>
                    <li class="be-palette-empty" x-show="!paletteResults().length">{{ __('Nothing matches. Try fewer words.') }}</li>
                </ul>
                <p class="be-palette-foot"><kbd>↑</kbd> <kbd>↓</kbd> {{ __('move') }} · <kbd>{{ __('Enter') }}</kbd> {{ __('run') }} · <kbd>{{ __('Esc') }}</kbd> {{ __('Close') }}</p>
            </div>
        </div>
    </template>
    <template x-if="showAddBlockModal">
    <div class="modal-overlay" @click.self="showAddBlockModal = false">
        <div class="modal-content" x-modal="showAddBlockModal" style="max-width: 600px;" @click.stop>
            <div class="modal-header">
                <h3 class="modal-title">{{ __('Add block') }}</h3>
                <button @click="showAddBlockModal = false" class="modal-close" aria-label="{{ __('Close') }}">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                @include('bio::editor.add-block-modal')
            </div>
        </div>
    </div>
    </template>
    <template x-if="showLinkLibraryModal">
    <div class="modal-overlay" @click.self="showLinkLibraryModal = false" style="z-index: 10000;">
        <div class="modal-content" x-modal="showLinkLibraryModal" style="max-width: 500px;" @click.stop>
            <div class="modal-header">
                <h3 class="modal-title">{{ __('Link library') }}</h3>
                <button type="button" @click="showLinkLibraryModal = false" class="modal-close" aria-label="{{ __('Close') }}">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <div class="mb-4">
                    <input aria-label="{{ __('Search your links') }}" type="search" autocomplete="off" x-model="librarySearch" @input.debounce.300ms="fetchLibraryLinks()" placeholder="{{ __('Type to search your short links…') }}" class="form-input w-full">
                </div>
                <div class="space-y-2 max-h-[300px] overflow-y-auto custom-scrollbar">
                    <template x-if="libraryLoading">
                        <div class="text-center py-8 text-slate-500">
                            <svg aria-hidden="true" class="animate-spin motion-reduce:animate-none h-6 w-6 mx-auto mb-2 text-blue-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            {{ __('Loading…') }}
                        </div>
                    </template>
                    <template x-if="!libraryLoading && libraryError">
                        <p role="alert" class="rounded-lg bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300" x-text="libraryError"></p>
                    </template>
                    <template x-if="!libraryLoading && !libraryError && libraryLinks.length === 0">
                        <div class="text-center py-8 text-slate-500">
                            <p>{{ __('No links found') }}</p>
                            <p class="text-xs mt-1">{{ __('Create short links in LinkHop to see them here.') }}</p>
                        </div>
                    </template>
                    <template x-for="link in libraryLinks" :key="link.id">
                        <button type="button" @click="selectLibraryLink(link)" class="w-full text-left p-3 rounded-lg hover:bg-slate-100 focus-visible:bg-slate-100 dark:focus-visible:bg-slate-800 dark:hover:bg-slate-800 transition-colors border border-transparent hover:border-slate-200 dark:hover:border-slate-700 group">
                            <div class="flex justify-between items-start">
                                <div class="font-medium text-sm text-slate-900 dark:text-white group-hover:text-blue-600 transition-colors" x-text="link.title || @js(__('Untitled'))"></div>
                                <span class="text-[10px] px-1.5 py-0.5 rounded-sm bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300 font-mono">{{ __('Short link') }}</span>
                            </div>
                            <div class="text-xs text-blue-600 dark:text-blue-400 font-mono mt-1" x-text="link.short_url"></div>
                            <div class="text-xs text-slate-400 truncate mt-0.5" x-text="link.url"></div>
                        </button>
                    </template>
                </div>
            </div>
        </div>
    </div>
    </template>
    <template x-if="showSocialPicker">
    <div class="modal-overlay" @click.self="showSocialPicker = false">
        <div class="modal-content" x-modal="showSocialPicker" style="max-width: 480px;" @click.stop>
            <div class="modal-header">
                <h3 class="modal-title">{{ __('Add Social Icon') }}</h3>
                <button @click="showSocialPicker = false" class="modal-close" aria-label="{{ __('Close') }}">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body p-0">
                <div class="p-4 border-b border-(--editor-border)">
                    <input aria-label="{{ __('Search platforms') }}" type="text" x-model="socialSearch" placeholder="{{ __('Search platforms') }}" 
                           class="form-input" autocomplete="off" data-lpignore="true" data-1p-ignore="true">
                </div>
                <div class="max-h-80 overflow-y-auto">
                    <template x-for="(platform, id) in filteredPlatforms" :key="id">
                        <button @click="selectSocialPlatform(id)" 
                                class="w-full flex items-center gap-3 px-4 py-3 hover:bg-slate-100 dark:hover:bg-slate-700/50 border-b border-(--editor-border)/50 transition-colors">
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center" 
                                 :style="{ backgroundColor: platform.color || '#6b7280' }">
                                <img :src="'/images/brands/' + (platform.icon || id + '.svg') + '?v=20251212'" 
                                     class="w-6 h-6" style="filter: brightness(0) invert(1);" 
                                     data-fallback-src="/images/brands/link.svg?v=20251212">
                            </div>
                            <div class="flex-1 text-left">
                                <div class="text-sm font-medium editor-text" x-text="platform.name"></div>
                                <div class="text-xs editor-text-muted" x-text="platform.placeholder"></div>
                            </div>
                            <svg class="w-5 h-5 editor-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </button>
                    </template>
                </div>
            </div>
        </div>
    </div>
    </template>
    <!-- Social Link Editor Modal -->
    <div x-show="showSocialEditor" x-cloak class="modal-overlay" @click.self="cancelSocialEdit()">
        <template x-if="editingSocial">
            <div class="modal-content" x-modal="showSocialEditor" data-modal-close="cancelSocialEdit()" style="max-width: 420px;" @click.stop>
                <div class="modal-header">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center" 
                             :style="{ backgroundColor: platforms[editingSocial.platform]?.color || '#6b7280' }">
                            <img :src="getIconUrl(editingSocial.platform || 'link', 'ffffff')" 
                                 class="w-6 h-6"
                                 x-on:error="if (!$el.dataset.fallbackDone) { $el.dataset.fallbackDone = 1; $el.src = '/images/brands/' + (editingSocial.platform || 'link') + '.svg?v=20251212'; }">
                        </div>
                        <h3 class="modal-title" x-text="$tr('Add :name link', { name: platforms[editingSocial.platform]?.name || $tr('social') })"></h3>
                    </div>
                    <button @click="cancelSocialEdit()" class="modal-close" aria-label="{{ __('Close') }}">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label for="bfindex-30" class="form-label" x-text="$tr(':name: user name or address', { name: platforms[editingSocial.platform]?.name || '' })"></label>
                        <input id="bfindex-30" type="text" 
                               x-model="editingSocial.value"
                               :placeholder="platforms[editingSocial.platform]?.placeholder || $tr('User name or address')"
                               class="form-input"
                               autocomplete="off" data-lpignore="true" data-1p-ignore="true"
                               @keydown.enter="saveSocialEdit()">
                        <p class="text-xs editor-text-muted mt-2">
                            <span x-text="$tr('Example: :example', { example: platforms[editingSocial.platform]?.placeholder || '@username' })"></span>
                        </p>
                    </div>
                </div>
                <div class="modal-footer flex justify-end gap-3">
                    <button @click="cancelSocialEdit()" class="btn btn-secondary">{{ __('Cancel') }}</button>
                    <button @click="saveSocialEdit()" class="btn btn-primary" :disabled="!editingSocial.value?.trim()">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                        </svg>
                        {{ __('Save') }}
                    </button>
                </div>
            </div>
        </template>
    </div>
    <template x-if="showTextEditor">
    <div class="modal-overlay" @click.self="showTextEditor = false">
        <div class="modal-content" x-modal="showTextEditor" style="max-width: 600px;" @click.stop>
            <div class="modal-header">
                <button type="button" x-show="textEditorIsNew" @click="backToAddBlock()" class="be-backbtn" x-cloak>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                    {{ __('Back') }}
                </button>
                <h3 class="modal-title">{{ __('Edit text') }}</h3>
                <button @click="showTextEditor = false" class="modal-close" aria-label="{{ __('Close') }}">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <div class="flex flex-wrap gap-1 p-2 rounded-t-lg" style="background: var(--editor-card-bg);">
                    <button aria-label="{{ __('Bold') }}" @click="formatText('bold')" class="p-2 hover:bg-slate-100 dark:hover:bg-slate-700 rounded-sm" title="{{ __('Bold') }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 4h8a4 4 0 014 4 4 4 0 01-4 4H6z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 12h9a4 4 0 014 4 4 4 0 01-4 4H6z"/>
                        </svg>
                    </button>
                    <button aria-label="{{ __('Italic') }}" @click="formatText('italic')" class="p-2 hover:bg-slate-100 dark:hover:bg-slate-700 rounded-sm" title="{{ __('Italic') }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <line x1="19" y1="4" x2="10" y2="4" stroke-width="2"/>
                            <line x1="14" y1="20" x2="5" y2="20" stroke-width="2"/>
                            <line x1="15" y1="4" x2="9" y2="20" stroke-width="2"/>
                        </svg>
                    </button>
                    <button aria-label="{{ __('Underline') }}" @click="formatText('underline')" class="p-2 hover:bg-slate-100 dark:hover:bg-slate-700 rounded-sm" title="{{ __('Underline') }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 4v7a5 5 0 0010 0V4"/>
                            <line x1="4" y1="21" x2="20" y2="21" stroke-width="2"/>
                        </svg>
                    </button>
                    <button aria-label="{{ __('Strikethrough') }}" @click="formatText('strikeThrough')" class="p-2 hover:bg-slate-100 dark:hover:bg-slate-700 rounded-sm" title="{{ __('Strikethrough') }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.5 9.5c0-2.5-2-4.5-4.5-4.5s-4.5 2-4.5 4.5"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6.5 14.5c0 2.5 2 4.5 4.5 4.5s4.5-2 4.5-4.5"/>
                            <line x1="4" y1="12" x2="20" y2="12" stroke-width="2"/>
                        </svg>
                    </button>
                    <div class="w-px h-6 mx-1 self-center" style="background: var(--editor-border);"></div>
                    <button aria-label="{{ __('Align left') }}" @click="formatText('justifyLeft')" class="p-2 hover:bg-slate-100 dark:hover:bg-slate-700 rounded-sm" title="{{ __('Align left') }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <line x1="3" y1="6" x2="21" y2="6" stroke-width="2"/>
                            <line x1="3" y1="12" x2="15" y2="12" stroke-width="2"/>
                            <line x1="3" y1="18" x2="18" y2="18" stroke-width="2"/>
                        </svg>
                    </button>
                    <button aria-label="{{ __('Align center') }}" @click="formatText('justifyCenter')" class="p-2 hover:bg-slate-100 dark:hover:bg-slate-700 rounded-sm" title="{{ __('Align center') }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <line x1="3" y1="6" x2="21" y2="6" stroke-width="2"/>
                            <line x1="6" y1="12" x2="18" y2="12" stroke-width="2"/>
                            <line x1="4" y1="18" x2="20" y2="18" stroke-width="2"/>
                        </svg>
                    </button>
                    <button aria-label="{{ __('Align right') }}" @click="formatText('justifyRight')" class="p-2 hover:bg-slate-100 dark:hover:bg-slate-700 rounded-sm" title="{{ __('Align right') }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <line x1="3" y1="6" x2="21" y2="6" stroke-width="2"/>
                            <line x1="9" y1="12" x2="21" y2="12" stroke-width="2"/>
                            <line x1="6" y1="18" x2="21" y2="18" stroke-width="2"/>
                        </svg>
                    </button>
                </div>
                <div x-ref="richTextEditor" 
                     contenteditable="true" 
                     class="min-h-[250px] p-4 rounded-b-lg focus:outline-hidden editor-text"
                     style="min-height: 200px; background: var(--editor-input-bg); border: 1px solid var(--editor-border); border-top: none;"
                     @input="updateTextBlockContent($event)">
                </div>
            </div>
            <div class="modal-footer">
                <button @click="showTextEditor = false" class="btn btn-secondary">{{ __('Cancel') }}</button>
                <button @click="saveTextBlock()" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </div>
    </div>
    </template>
    <template x-if="showImageUploader">
    <div class="modal-overlay" @click.self="showImageUploader = false">
        <div class="modal-content" x-modal="showImageUploader" style="max-width: 500px;" @click.stop>
            <div class="modal-header">
                <button type="button" x-show="true" @click="backToAddBlock()" class="be-backbtn" x-cloak>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                    {{ __('Back') }}
                </button>
                <h3 class="modal-title">{{ __('Add picture') }}</h3>
                <button @click="showImageUploader = false" class="modal-close" aria-label="{{ __('Close') }}">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <div class="flex gap-2 mb-4">
                    <button @click="imageUploadTab = 'upload'" 
                            :class="imageUploadTab === 'upload' ? 'bg-blue-600 text-white' : 'btn-secondary'"
                            class="flex-1 py-2 rounded-lg text-sm font-medium transition-colors">
                        {{ __('Upload file') }}
                    </button>
                    <button @click="imageUploadTab = 'url'" 
                            :class="imageUploadTab === 'url' ? 'bg-blue-600 text-white' : 'btn-secondary'"
                            class="flex-1 py-2 rounded-lg text-sm font-medium transition-colors">
                        {{ __('From URL') }}
                    </button>
                    @if (\Hop\Bio\Support\PixelHopMedia::enabled())
                    <button x-show="pixelhopAvailable()" @click="openPixelHop('image-new')"
                            class="flex-1 py-2 rounded-lg text-sm font-medium transition-colors btn-secondary">
                        {{ __('Choose from PixelHop') }}
                    </button>
                    @endif
                </div>
                <div x-show="imageUploadTab === 'upload'">
                    <div class="border-2 border-dashed border-(--editor-border) rounded-xl p-8 text-center" :class="{ 'border-indigo-500': imageDropOver }"
                         @dragover.prevent="imageDropOver = true" @dragleave="imageDropOver = false" @drop.prevent="imageDropOver = false; dropImageBlock($event)">
                        <input aria-label="{{ __('Upload picture') }}" type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/bmp" class="hidden" x-ref="imageBlockInput" @change="uploadImageBlock($event)">
                        <svg class="w-12 h-12 mx-auto editor-text-muted mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        <p class="editor-text-muted mb-2">{{ __('Drag and drop or click to upload') }}</p>
                        <button @click="$refs.imageBlockInput.click()" class="btn btn-secondary">{{ __('Choose File') }}</button>
                    </div>
                </div>
                <!-- URL Tab -->
                <div x-show="imageUploadTab === 'url'">
                    <div class="form-group">
                        <label for="bfindex-31" class="form-label">{{ __('Picture address') }}</label>
                        <input id="bfindex-31" type="url" x-model="imageBlockUrl" class="form-input" placeholder="https://example.com/image.jpg">
                    </div>
                    <div class="form-group">
                        <label for="bfindex-32" class="form-label">{{ __('Description for screen readers (optional)') }}</label>
                        <input id="bfindex-32" type="text" x-model="imageBlockAlt" class="form-input" placeholder="{{ __('What the picture shows') }}">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button @click="showImageUploader = false" class="btn btn-secondary">{{ __('Cancel') }}</button>
                <button @click="saveImageBlock()" class="btn btn-primary">{{ __('Add picture') }}</button>
            </div>
        </div>
    </div>
    </template>
    @if (\Hop\Bio\Support\PixelHopMedia::enabled())
    {{-- "Choose from PixelHop": the member's own PixelHop pictures, listed through /bio/media/pixelhop. The file stays in PixelHop. --}}
    <template x-if="pixelhop.open">
    <div class="modal-overlay" @click.self="closePixelHop()" style="z-index: 10002;"> {{-- above the icon dialog (10001), which also offers the picker --}}
        <div class="modal-content pixelhop-picker" x-modal="pixelhop.open" data-modal-close="closePixelHop()" style="max-width: 640px;" @click.stop>
            <div class="modal-header">
                <h3 class="modal-title">{{ __('Choose from PixelHop') }}</h3>
                <button type="button" @click="closePixelHop()" class="modal-close" aria-label="{{ __('Close') }}">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="modal-body">
                <p class="text-xs editor-text-muted mb-3">{{ __('Your pictures stay in PixelHop; this page only keeps their address. Private, password-protected and expiring pictures are not offered.') }}</p>
                <p x-show="pixelhop.hotlinksBlocked" x-cloak role="alert" class="mb-3 rounded-lg bg-amber-500/10 p-3 text-sm text-amber-700 dark:text-amber-300" x-text="pixelhopStrings().hotlinks"></p>
                <p x-show="pixelhop.error" x-cloak role="alert" class="mb-3 rounded-lg bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300" x-text="pixelhop.error"></p>
                <p x-show="!pixelhop.loading && !pixelhop.error && pixelhop.loaded && pixelhop.items.length === 0" x-cloak class="text-sm editor-text-muted" x-text="pixelhop.type === 'pdf' ? pixelhopStrings().emptyPdf : pixelhopStrings().empty"></p>
                <ul class="pixelhop-grid" x-show="pixelhop.items.length" role="list">
                    <template x-for="item in pixelhop.items" :key="item.id">
                        <li>
                            <button type="button" class="pixelhop-item" :class="{ 'is-picked': pixelhop.picked.includes(item.id) }" @click="pickPixelHop(item)"
                                    :aria-label="(item.title || item.id) + (item.album ? ' · ' + item.album : '')" :aria-pressed="pixelhop.picked.includes(item.id) ? 'true' : 'false'">
                                <img :src="item.thumb_url" alt="" loading="lazy" decoding="async" :width="item.width || null" :height="item.height || null">
                                <span class="pixelhop-item-title" x-text="item.title || item.id"></span>
                                <span class="pixelhop-item-meta" x-text="[item.album, item.width && item.height ? item.width + '×' + item.height : ''].filter(Boolean).join(' · ')"></span>
                            </button>
                        </li>
                    </template>
                </ul>
                <p x-show="pixelhop.loading" x-cloak class="text-sm editor-text-muted mt-3" role="status">{{ __('Loading…') }}</p>
            </div>
            <div class="modal-footer">
                <button type="button" x-show="pixelhop.next && !pixelhop.loading" x-cloak @click="loadPixelHop(true)" class="btn btn-secondary">{{ __('Load more') }}</button>
                <button type="button" @click="closePixelHop()" class="btn btn-secondary" x-text="pixelhop.picked.length ? @js(__('Done')) : @js(__('Cancel'))"></button>
            </div>
        </div>
    </div>
    </template>
    @endif
</div>
@endsection
@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
(function () {
    // Pauses file inputs while the server is low on disk (see UploadStorage), checked every 30 s while visible.
    function refreshStorage() {
        fetch(@json(route('bio.upload-status')), { cache: 'no-store', headers: { Accept: 'application/json' } })
            .then(r => { if (!r.ok) throw new Error(); return r.json(); })
            .then(status => {
                const warning = document.getElementById('bio-storage-warning');
                if (!warning) return;
                warning.hidden = status.available;
                warning.textContent = status.message;
                document.querySelectorAll('input[type="file"]').forEach(input => {
                    if (!status.available && !input.disabled) { input.dataset.storagePaused = '1'; input.disabled = true; }
                    else if (status.available && input.dataset.storagePaused) { delete input.dataset.storagePaused; input.disabled = false; }
                });
            }).catch(() => {});
    }
    refreshStorage();
    setInterval(() => { if (!document.hidden) refreshStorage(); }, 30000);
})();
</script>
@endpush
