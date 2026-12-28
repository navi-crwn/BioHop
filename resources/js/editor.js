// The bio editor (Alpine component). Loaded as a module only on the editor page and cached by the browser;
// the page's data comes in as JSON from <script id="bio-editor-config"> instead of being printed into the page.
import { confirmDialog } from './dialogs';
import { browserZone, hasHours, zoneList, zoneOf, zoneToStore } from './rule-zone';
import { payCheck, emptyPay } from './pay-shared.js';
import { orderByIds, sameOrder, dropStray, finishDrop, reorderRequest, reorderFailure } from './drop-move.js';
import { addOnce, removeById, postToPreview } from './editor-safe.js';
import { sanitizeHtml, plainText } from './safe-html.js';
import { isDeadButton } from './block-address.js';
import PAY_FORMATS from '../pay/formats.json';
import { loadOpenCollections, saveOpenCollections, withCollection, keepTogether, stepOver, toReveal } from './open-collections.js';

const CONFIG = JSON.parse(document.getElementById('bio-editor-config').textContent);
// Titles and messages of the editor's dialogs, already in the member's language (editor/index.blade.php).
// say('deleteBlocks', { count: 3 }) fills the :count style placeholders.
const say = (key, vars = {}) => {
    const d = (CONFIG.dialogs || {})[key] || {};
    const fill = (text) => (text ? String(text).replace(/:(\w+)/g, (m, k) => (k in vars ? vars[k] : m)) : undefined);
    return { title: fill(d.title), message: fill(d.message), ok: fill(d.ok) };
};
const csrf = () => document.head.querySelector('meta[name="csrf-token"]')?.content || '';
// Profile picture, pictures, cover, background, share picture and favicon are raster only (the server refuses SVG):
// say so before the upload, in the member's language. Icons and the QR logo take SVG and do not use this.
const isSvg = (file) => !!file && (file.type === 'image/svg+xml' || /\.svgz?$/i.test(file.name || ''));
const RASTER_ONLY = () => (CONFIG.uploads || {}).rasterOnly || 'SVG cannot be used here. Use a PNG, JPG, WebP or GIF picture.';
// A file over the server's limit (Hop\Bio\Support\UploadLimits, the same numbers), said before the upload in the member's
// language: tooBig(file, 'icon') is the sentence to show, or '' when the size is fine.
const tooBig = (file, kind) => {
    const up = CONFIG.uploads || {}, max = (up.max || {})[kind];
    return max && file.size > max ? (up.tooBig || {})[kind] || up.tooLarge || 'The file is too large.' : '';
};
// The reason an upload was refused (422 names the field), not only "Upload failed".
// 413 comes from PHP or the web server in front of it, so its text is not ours.
const uploadError = (data, field, status) => data?.errors?.[field]?.[0]
    || (status === 413 ? (CONFIG.uploads || {}).tooLarge || 'The file is too large.' : data?.message || (CONFIG.uploads || {}).failed || 'Upload failed');
// The screen-reader line after a block or social icon moved, in the member's language (CONFIG.reorder.moved).
const movedTo = (name, position, total) => String((CONFIG.reorder || {}).moved || ':name moved to position :position of :total')
    .replace(/:(name|position|total)/g, (m, k) => ({ name, position, total })[k]);
// Static lookups are frozen: Alpine skips frozen objects, so ~400 brands are not made reactive and not watched.
const PLATFORMS = Object.freeze(CONFIG.platforms);
const THEMES = Object.freeze(CONFIG.themes);
// Editor API URLs follow the *saved* slug, so renaming the page doesn't break later requests.
// Fields the editor never sends back: the server owns them, or they have their own endpoints.
const NOT_SAVED = new Set(['id', 'user_id', 'links', 'user', 'created_at', 'updated_at', 'deleted_at']);
window.bioEditorSlug = CONFIG.bioPage.slug;
window.bioEditorUrl = (path = '') => '/bio/' + encodeURIComponent(window.bioEditorSlug) + path;


// The block picker and the command palette read the same list: [group, [type, label, hint, colour, icon path, action, keywords]].
// action: add = open the block form, quick = text/image quick editors, divider = add at once.
const BLOCK_CATALOG = [
    ['Essentials', [
        ['link', 'Link', 'A button to any address', '#2563eb', 'M13.8 10.2a4 4 0 00-5.7 0l-4 4a4 4 0 105.7 5.7l1.1-1.1m-.8-4.9a4 4 0 005.7 0l4-4a4 4 0 00-5.7-5.7l-1.1 1.1', 'add', 'url website button'],
        ['text', 'Text', 'A paragraph with formatting', '#16a34a', 'M4 6h16M4 12h10M4 18h14', 'quick', 'paragraph note about'],
        ['header', 'Header', 'A title that splits the page', '#7c3aed', 'M5 5v14M19 5v14M5 12h14', 'add', 'heading title section'],
        ['image', 'Image', 'A picture, tap to enlarge', '#e11d48', 'M4 16l4.6-4.6a2 2 0 012.8 0L16 16m-2-2l1.6-1.6a2 2 0 012.8 0L20 14M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z', 'quick', 'photo picture'],
        ['divider', 'Divider', 'A line between groups', '#475569', 'M20 12H4', 'divider', 'line separator'],
    ]],
    ['Media & embeds', [
        ['youtube', 'YouTube', 'A video that plays on the page', '#dc2626', 'M14.7 12L10 9v6l4.7-3zM21 12a9 9 0 11-18 0 9 9 0 0118 0z', 'add', 'video'],
        ['music', 'Music', 'Spotify, SoundCloud, Apple Music or YouTube Music', '#16a34a', 'M9 19V6l12-3v13M9 19a3 3 0 11-6 0 3 3 0 016 0zm12-3a3 3 0 11-6 0 3 3 0 016 0z', 'add', 'spotify soundcloud apple youtube music podcast audio track album playlist'],
        ['audio', 'Audio clip', 'Your own recording, up to 12 MB', '#c026d3', 'M12 3v10m0 0a3 3 0 100 6 3 3 0 000-6zm0 0V3m6 6v4a6 6 0 01-12 0V9', 'add', 'voice podcast sample mp3'],
        ['carousel', 'Picture carousel', 'Swipe through up to 10 pictures', '#ea580c', 'M4 16l4.6-4.6a2 2 0 012.8 0L16 16m-2-2l1.6-1.6a2 2 0 012.8 0L20 14M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z', 'add', 'gallery slider photos'],
        ['pdf', 'PDF document', 'A menu, price list or catalogue', '#dc2626', 'M7 21h10a2 2 0 002-2V9l-6-6H7a2 2 0 00-2 2v14a2 2 0 002 2zm6-18v6h6', 'add', 'file menu catalogue'],
    ]],
    ['Shop & promotion', [
        ['product', 'Product', 'Picture, price, variants and stock', '#db2777', 'M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z', 'add', 'shop sell price store'],
        ['collection', 'Collection', 'A titled group of blocks', '#d97706', 'M4 6h16M4 12h16M4 18h7', 'add', 'group section category'],
        ['goal', 'Goal bar', 'A progress bar toward a target', '#059669', 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6', 'add', 'progress fundraising'],
        ['pay', 'Receive payment', 'A QR code for your bank or wallet', '#0d9488', 'M3 7h18v10H3V7zm0 3h18M7 14h3', 'add', 'payment qr bank wallet donate tip paypal'],
    ]],
    ['Smart & conversion', [
        ['form', 'Sign-up form', 'Collect names, e-mails or numbers', '#4f46e5', 'M3 8l7.9 5.3a2 2 0 002.2 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z', 'add', 'lead newsletter subscribe contact'],
        ['countdown', 'Countdown', 'Time left to a launch or sale', '#0891b2', 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z', 'add', 'timer event launch'],
        ['vcard', 'Contact card', 'A button that saves you to contacts', '#0d9488', 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z', 'add', 'vcard phone address book'],
        ['map', 'Location', 'A map with an address', '#0d9488', 'M17.7 16.7L13.4 20.9a2 2 0 01-2.8 0l-4.2-4.2a8 8 0 1111.3 0zM15 11a3 3 0 11-6 0 3 3 0 016 0z', 'add', 'address place'],
        ['faq', 'FAQ', 'Questions that open to answers', '#6366f1', 'M8.2 9a3 3 0 115.8 1c-.7 1-2 1.3-2 2.5M12 17h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z', 'add', 'questions answers help'],
    ]],
];
// Names and hints the server translated (CONFIG.blockText: type => [name, hint]) replace the English ones.
BLOCK_CATALOG.forEach(([, items]) => items.forEach((i) => { const t = (CONFIG.blockText || {})[i[0]]; if (t) { i[1] = t[0]; i[2] = t[1]; } }));

// The Design tab: six sub-tabs, one section at a time; the last one used is remembered per browser.
window.designTab = function() {
    const KEY = 'bio-design-section';
    const sections = [['header', 'Header'], ['theme', 'Theme'], ['wallpaper', 'Wallpaper'], ['text', 'Text'], ['buttons', 'Buttons']];
    let saved = '';
    try { saved = localStorage.getItem(KEY) || ''; } catch (e) {}
    return {
        sections,
        current: sections.some(s => s[0] === saved) ? saved : 'header',
        select(key) {
            this.current = key;
            try { localStorage.setItem(KEY, key); } catch (e) {}
        },
        step(dir) {
            const i = sections.findIndex(s => s[0] === this.current);
            const next = sections[(i + dir + sections.length) % sections.length][0];
            this.select(next);
            this.$nextTick(() => document.getElementById('design-tab-' + next)?.focus());
        },
    };
};

// The Settings tab: its cards are grouped into sub-tabs; the last one used is remembered.
window.settingsTab = function() {
    const KEY = 'bio-settings-section';
    const sections = [['search', 'Search & sharing'], ['privacy', 'Privacy'], ['tools', 'Tools'], ['safety', 'Versions']];
    let saved = '';
    try { saved = localStorage.getItem(KEY) || ''; } catch (e) {}
    return {
        sections,
        group: sections.some(s => s[0] === saved) ? saved : 'search',
        label(key) {
            const words = CONFIG.ui || {};
            return { search: words.setSearch, privacy: words.setPrivacy, tools: words.setTools, safety: words.setSafety }[key] || sections.find(s => s[0] === key)[1];
        },
        select(key) {
            if (!sections.some(s => s[0] === key)) return;
            this.group = key;
            try { localStorage.setItem(KEY, key); } catch (e) {}
        },
        step(dir) {
            const i = sections.findIndex(s => s[0] === this.group);
            const next = sections[(i + dir + sections.length) % sections.length][0];
            this.select(next);
            this.$nextTick(() => document.getElementById('settings-tab-' + next)?.focus());
        },
    };
};

window.bioEditorV2 = function() {
    return {
        // State
        activeTab: 'links',
        previewMode: 'mobile',
        saving: false,
        hasUnsavedChanges: false,
        // saved | dirty | saving | error: shown next to the Save button
        saveState: 'saved',
        saveError: '',
        fieldErrors: {},
        autosave: true,
        copied: false, // "Copy page link" just succeeded; the button shows a check for a moment
        previewOpen: false,
        // The one-time notice after a page is created: it is not offered to search engines until the owner turns that on.
        indexingNotice: !!CONFIG.indexingNotice,
        showDiscardModal: false,
        announcement: '',
        pendingNavigation: null,
        editingBlock: null,
        blockTab: 'content', // the section of the block form that shows: content | look | schedule | advanced
        showAddBlockModal: false,
        blockCategoryFilter: 'all',
        blockSearch: '',
        pages: CONFIG.pages || [],
        showSocialPicker: false,
        showSocialEditor: false,
        editingSocial: null,
        showTextEditor: false,
        showImageUploader: false,
        imageDropOver: false,
        showIconPicker: false,
        showPassword: false,
        socialSearch: '',
        iconSearch: '',
        imageUploadTab: 'upload',
        imageBlockUrl: '',
        imageBlockAlt: '',
        imageBlockLink: '',
        // "Choose from PixelHop" (CONFIG.pixelhop is null while the picker is off): target says where a pick goes.
        pixelhop: { open: false, target: null, type: 'image', items: [], next: '', total: 0, loading: false, loaded: false, error: '', hotlinksBlocked: false, picked: [], unavailable: false },
        textEditorBlock: null,
        iconPickerBlock: null,
        editingTextBlock: null,
        urlInputTimeout: null,
        previewUrl: CONFIG.previewUrl,
        previewReady: false,
        previewHeight: 0, // the preview page's own height: the editor scrolls the frame, the frame does not scroll
        deletedBlockIds: [],
        // Last server revision this tab has seen; a save from another tab makes the next save fail with 409 (L2).
        _baseUpdatedAt: null,
        _saveInFlight: false,
        _saveQueued: false,
        _orderDirty: false,
        // Link Library State
        showLinkLibraryModal: false,
        librarySearch: '',
        libraryLinks: [],
        libraryError: '',
        libraryTurn: 0,
        libraryLoading: false,
        linkInputMode: 'create', // 'create' or 'existing'
        shortening: false, // "Shorten this URL" is waiting for LinkHop
        dirtyBlockIds: new Set(), // Track which blocks have been modified
        // Data
        platforms: PLATFORMS,
        bioPage: CONFIG.bioPage,
        blocks: CONFIG.blocks,
        // What a moderator decided about this page and its blocks: { page, mark, markText, blocks: { id: reason } }.
        moderation: CONFIG.moderation || { page: null, mark: 'none', markText: null, blocks: {} },
        archived: CONFIG.archived || [],
        selectMode: false,
        selectedIds: [],
        // Collections open in the Build list (by block id). Closed by default; remembered in this browser.
        openCollections: {},
        showArchived: false,
        brands: PLATFORMS,
        // Themes - using hex colors only for input compatibility
        themes: THEMES,
        // Sortable instances
        blocksSortable: null,
        socialsSortable: null,
        // Computed
        get filteredPlatforms() {
            const search = this.socialSearch.toLowerCase();
            if (!search) return this.platforms;
            return Object.fromEntries(
                Object.entries(this.platforms).filter(([key, val]) => 
                    val.name.toLowerCase().includes(search) || key.includes(search)
                )
            );
        },
        get filteredBrands() {
            const search = this.iconSearch.toLowerCase();
            if (!search) return this.brands;
            return Object.fromEntries(
                Object.entries(this.brands).filter(([key, val]) => 
                    val.name.toLowerCase().includes(search) || key.includes(search)
                )
            );
        },
        // The sections of the block form; a section with nothing in it for this kind of block is not offered.
        get retiredTypes() { return ['whatsapp']; },
        blockTabs() {
            const t = this.editingBlock?.type;
            if (!t || ['divider', 'spacer'].includes(t)) return [];
            if (this.retiredTypes.includes(t)) return [['content']];
            const tabs = [['content'], ...(t === 'link' ? [['look']] : []), ['schedule'], ...(['link', 'product', 'app'].includes(t) ? [['advanced']] : [])];
            return tabs;
        },
        blockTabLabel(key) {
            const words = CONFIG.ui || {};
            return { content: words.tabContent || 'Content', look: words.tabLook || 'Look', schedule: words.tabSchedule || 'Schedule', advanced: words.tabAdvanced || 'Advanced', aria: words.blockTabs || 'Block sections' }[key] || key;
        },
        get isBlockValid() {
            if (!this.editingBlock) return false;
            if (this.editingBlock._urlError) return false;
            return !isDeadButton(this.editingBlock);
        },
        init() {
            // Expose bioPage to window for child components (like qrGenerator)
            window.bioEditorData = { bioPage: this.bioPage };
            this.openCollections = loadOpenCollections(window.localStorage);
            // ?tab=profile|links|socials|appearance|settings opens that tab (the dashboard checklist links here)
            const wanted = new URLSearchParams(location.search).get('tab');
            if (['profile', 'links', 'socials', 'appearance', 'settings'].includes(wanted)) this.activeTab = wanted;
            this.$nextTick(() => {
                this.initSortable();
            });
            // Initialize social_links if not exists
            if (!this.bioPage.social_links) {
                this.bioPage.social_links = [];
            }
            // Stable client-side keys for x-for / drag sorting (stripped before saving)
            this.bioPage.social_links.forEach(s => { s._uid ??= this.uid(); });
            this._baseUpdatedAt = this.bioPage.updated_at || null;
            // An old adult or sensitive page may still hold "yes" from before the rule. The server stores "no" for it and the
            // page is not offered anyway, so the switch shows "no" from the start (before the snapshot: not an unsaved change).
            if (this.indexingLocked()) this.bioPage.allow_indexing = false;
            // What the server has, per page field: a save sends only the fields that differ from this.
            this._pageSnap = this.pageSnapshot();
            this._blockSnap = {};
            this.blocks.forEach(b => { this._blockSnap[b.id] = this.blockKey(b); });
            try { this.autosave = localStorage.getItem('bio-autosave') !== 'off'; } catch (e) {}
            // Listen for preview ready
            window.addEventListener('message', (event) => {
                if (event.origin !== window.location.origin) return;
                if (event.data?.type === 'preview-size') {
                    this.previewHeight = Math.min(20000, Math.max(0, Number(event.data.height) || 0));
                    return;
                }
                if (event.data?.type === 'preview-ready') {
                    this.previewReady = true;
                    this._pvLast = {};
                    this.sendPreviewUpdate();
                }
            });
            // One cheap watcher instead of two deep ones: it reads the editor's data a few levels deep (so any change
            // re-runs it) without serialising it, which used to cost milliseconds per keystroke.
            const read = (o, depth) => {
                if (o && typeof o === 'object') for (const k in o) if (depth > 0) read(o[k], depth - 1);
            };
            let first = true;
            Alpine.effect(() => {
                read(this.bioPage, 3);
                read(this.blocks, 3);
                if (first) { first = false; return; }
                queueMicrotask(() => this.onModelChanged());
            });
            // Warn only when something is still unsaved or on its way
            window.addEventListener('beforeunload', (e) => {
                if (this.hasUnsavedChanges || this._saveInFlight) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });
            // Leaving the tab saves what is pending
            document.addEventListener('visibilitychange', () => {
                if (document.hidden && this.hasUnsavedChanges && !this._autoBlocked) this.saveBioPage();
            });
            document.addEventListener('keydown', (e) => {
                if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                    e.preventDefault();
                    this._autoBlocked = false;
                    this.saveBioPage();
                }
            });
            // A block form always opens on its first section.
            this.$watch(() => this.editingBlock?.id, () => { this.blockTab = 'content'; });
            this.$watch('previewOpen', open => { document.documentElement.style.overflow = open ? 'hidden' : ''; });
            // A page that becomes adult or sensitive in the editor goes out of search at once (the server refuses it otherwise).
            this.$watch(() => this.indexingLocked(), locked => { if (locked) this.bioPage.allow_indexing = false; });
        },
        // Adult and sensitive pages cannot be offered to search engines.
        indexingLocked() {
            const warning = this.bioPage.content_warning || (this.bioPage.is_adult_content ? 'adult' : 'none');
            return !!this.bioPage.is_adult_content || warning !== 'none';
        },
        // "Open SEO settings" in the notice: the Settings tab, on its search group, where the switch is.
        openIndexingSettings() {
            this.indexingNotice = false;
            this.activeTab = 'settings';
            this.$nextTick(() => window.dispatchEvent(new CustomEvent('settings-section', { detail: 'search' })));
        },
        // hel.ink and the HOP apps (note, pixel, link, bio, ...): kept as typed, never wrapped in a short link.
        isFamilyUrl(url) {
            try {
                const host = new URL(url).hostname.toLowerCase();
                return host === 'hel.ink' || host.endsWith('.hel.ink') || CONFIG.familyHosts.includes(host);
            } catch (e) {
                return false;
            }
        },
        uid() {
            return Math.random().toString(36).slice(2, 10);
        },
        // ---- change tracking: per field, so a save sends only what changed ----
        pageSnapshot() {
            const raw = Alpine.raw(this.bioPage), out = {};
            for (const key of Object.keys(raw)) {
                if (NOT_SAVED.has(key)) continue;
                const value = key === 'social_links'
                    ? (raw[key] || []).map(({ _uid, ...rest }) => rest)
                    : raw[key];
                out[key] = JSON.stringify(value ?? null);
            }
            return out;
        },
        // Protection switched on, but there is no password yet: the page is still open to everybody.
        passwordMissing() {
            return !!this.bioPage.password_enabled && !CONFIG.hasPassword && !String(this.bioPage.password || '').trim();
        },
        changedPageKeys() {
            const now = this.pageSnapshot(), changed = [];
            for (const key of Object.keys(now)) {
                if (key === 'password_enabled' && this.passwordMissing()) continue; // saved together with the password
                if (now[key] !== this._pageSnap[key]) changed.push(key);
            }
            return changed;
        },
        // A block counts as changed when its content differs from what the server has (order has its own endpoint),
        // so a missing markBlockDirty() call can no longer make an edit silently not save.
        blockKey(block) {
            const out = {};
            for (const key of Object.keys(block)) {
                if (key[0] === '_' || key === 'is_new' || key === 'order' || key === 'id' || key === 'content_version') continue;
                out[key] = block[key];
            }
            return JSON.stringify(out);
        },
        changedBlocks() {
            return this.blocks.filter(b => b.id < 1000000000 && !b.is_new
                && (this.dirtyBlockIds.has(b.id) || this.blockKey(Alpine.raw(b)) !== this._blockSnap[b.id]));
        },
        hasPending() {
            return this.changedPageKeys().length > 0
                || this.changedBlocks().length > 0
                || this.deletedBlockIds.length > 0
                || this._orderDirty
                || this.blocks.some(b => b.id >= 1000000000 && !b.is_new);
        },
        // Called after every edit (not every frame: microtask-coalesced), and by code that changes data off to the side.
        checkForChanges() {
            this.hasUnsavedChanges = this.hasPending();
            if (this.saveState !== 'saving') this.saveState = this.hasUnsavedChanges ? (this.saveError && this._autoBlocked ? 'error' : 'dirty') : 'saved';
        },
        onModelChanged() {
            this._autoBlocked = false;
            this.queuePreview();
            clearTimeout(this._checkTimeout);
            this._checkTimeout = setTimeout(() => { this.checkForChanges(); this.scheduleAutosave(); }, 150);
        },
        // ---- autosave: Linktree-style, it just saves ----
        isComposing() {
            return !!(this.editingBlock || this.showTextEditor || this.showImageUploader || this.showSocialEditor
                || this.showIconPicker || this.showAddBlockModal || this.showLinkLibraryModal || this.showSocialPicker
                || this.showDiscardModal || this.pixelhop.open || this.saving);
        },
        scheduleAutosave() {
            clearTimeout(this._autoTimeout);
            if (!this.autosave || !this.hasUnsavedChanges || this._autoBlocked) return;
            this._autoTimeout = setTimeout(() => {
                if (this.isComposing()) { this.scheduleAutosave(); return; }
                this.saveBioPage();
            }, 1400);
        },
        toggleAutosave() {
            this.autosave = !this.autosave;
            try { localStorage.setItem('bio-autosave', this.autosave ? 'on' : 'off'); } catch (e) {}
            if (this.autosave) this.scheduleAutosave();
        },
        // ---- preview: one update per frame, only the parts that changed ----
        queuePreview() {
            if (this._pvRaf) return;
            this._pvRaf = requestAnimationFrame(() => { this._pvRaf = 0; this.sendPreviewUpdate(); });
        },
        debouncedPreviewUpdate() { this.queuePreview(); },
        debouncedCheckForChanges() { this.onModelChanged(); },
        async handleNavigation(url) {
            // Pending edits are saved first; only a failed save asks what to do.
            if (this.hasUnsavedChanges) {
                this._autoBlocked = false;
                await this.saveBioPage();
            }
            if (!this.hasUnsavedChanges) { window.location.href = url; return; }
            this.pendingNavigation = url;
            this.showDiscardModal = true;
        },
        confirmDiscard() {
            this.hasUnsavedChanges = false;
            this._saveInFlight = false;
            this.showDiscardModal = false;
            if (this.pendingNavigation) {
                window.location.href = this.pendingNavigation;
            } else {
                window.close();
            }
        },
        cancelDiscard() {
            this.showDiscardModal = false;
            this.pendingNavigation = null;
        },
        announce(message) {
            // Clear first so repeating the same message is still read out.
            this.announcement = '';
            this.$nextTick(() => { this.announcement = message; });
        },
        // Keyboard alternative to drag and drop (arrow keys on the drag handle).
        // ---- page speed: a plain estimate of how heavy the page is for a visitor on a phone -------------------------
        pageHealth() {
            const active = this.blocks.filter(b => b.is_active && !b.archived_at);
            const count = types => active.filter(b => types.includes(b.type)).length;
            const tips = [];
            let score = 100;
            const ext = v => (String(v || '').split('?')[0].match(/\.([a-z0-9]+)$/i) || [])[1]?.toLowerCase() || '';
            const embeds = count(['youtube', 'spotify', 'soundcloud', 'video', 'music']);
            if (embeds > 5) { score -= (embeds - 5) * 2; tips.push(`${embeds} videos or players. They load only when tapped, but a long page of them is tiring to scroll: keep the best five.`); }
            const maps = count(['map']);
            if (maps > 1) { score -= (maps - 1) * 2; tips.push(`${maps} maps. One map is enough for most pages.`); }
            const pictures = count(['image']) + active.filter(b => b.type === 'carousel').reduce((n, b) => n + ((b.settings?.images || []).length), 0);
            if (pictures > 10) { score -= Math.min(15, (pictures - 10)); tips.push(`${pictures} pictures. Every one is downloaded on a phone: show fewer or move some into a carousel.`); }
            if (active.length > 40) { score -= Math.min(15, active.length - 40); tips.push(`${active.length} blocks on one page. Group them in collections or split the page.`); }
            const anim = this.bioPage.background_animation;
            if (anim && anim !== 'none') { score -= anim === 'matrix' ? 10 : 6; tips.push('The background animation makes weak phones stutter. Visitors who save data or have little memory get a calm page automatically, but others see it.'); }
            const pixels = ['google_analytics_id', 'facebook_pixel_id', 'tiktok_pixel_id', 'gtm_id'].filter(k => this.bioPage[k]).length;
            if (pixels) { score -= pixels * 3; tips.push(`${pixels} tracking script${pixels > 1 ? 's' : ''}. They load only after the visitor agrees, but each one costs data.`); }
            const heavyFiles = [this.bioPage.avatar_url, this.bioPage.cover_image, this.bioPage.background_image, ...active.map(b => b.thumbnail_url)].filter(v => v && /^(\/?storage\/)?(avatars|bio-images|bio-thumbnails)\//.test(v));
            const gifs = heavyFiles.filter(v => ext(v) === 'gif').length;
            const old = heavyFiles.filter(v => ['png', 'jpg', 'jpeg'].includes(ext(v))).length;
            if (gifs) { score -= gifs * 8; tips.push(`${gifs} animated picture${gifs > 1 ? 's' : ''} (GIF). They are heavy for a phone: use a still picture where you can.`); }
            if (old) { score -= Math.min(8, old * 2); tips.push(`${old} older picture${old > 1 ? 's' : ''} not yet shrunk. New uploads are shrunk automatically; upload these again to make them light.`); }
            if (!this.bioPage.avatar_url && !this.bioPage.cover_image && !this.bioPage.background_image) score = Math.min(100, score + 0);
            score = Math.max(40, Math.round(score));
            const level = score >= 90 ? 'good' : score >= 70 ? 'ok' : 'heavy';
            return {
                score, level, tips,
                label: level === 'good' ? 'Fast' : level === 'ok' ? 'Good, could be lighter' : 'Heavy for a phone',
                summary: 'A rough estimate from what is on the page, not a measurement.',
            };
        },
        // ---- block picker (bento) and command palette --------------------------------------------------------
        blockGroups() {
            const q = this.blockSearch.trim().toLowerCase();
            return BLOCK_CATALOG.map(([title, items]) => ({
                title,
                items: items.filter(i => !q || (i[1] + ' ' + i[2] + ' ' + i[6] + ' ' + title).toLowerCase().includes(q)),
            })).filter(g => g.items.length);
        },
        runCatalogItem(item) {
            const type = item[0], action = item[5];
            if (action === 'quick') this.addQuickBlock(type);
            else if (action === 'divider') { this.addDividerInstant(); this.showAddBlockModal = false; }
            else this.addBlock(type);
        },
        paletteOpen: false,
        paletteQuery: '',
        paletteIndex: 0,
        openPalette() {
            this.paletteQuery = '';
            this.paletteIndex = 0;
            this.paletteOpen = true;
            this.$nextTick(() => this.$refs.paletteInput?.focus());
        },
        closePalette() { this.paletteOpen = false; },
        paletteCommands() {
            const cmds = [];
            BLOCK_CATALOG.forEach(([group, items]) => items.forEach(i => cmds.push({ group: 'Add a block', label: 'Add ' + i[1], hint: i[2], keys: i[6], run: () => { this.activeTab = 'links'; this.runCatalogItem(i); } })));
            [['profile', 'Profile'], ['links', 'Build (your blocks)'], ['socials', 'Socials'], ['appearance', 'Design'], ['settings', 'Settings']].forEach(([id, name]) =>
                cmds.push({ group: 'Go to', label: 'Open ' + name, hint: '', keys: id, run: () => { this.activeTab = id; } }));
            cmds.push({ group: 'Page', label: 'Copy the page link', hint: '', keys: 'share url', run: () => this.copyPageUrl() });
            if (this.bioPage.is_published) cmds.push({ group: 'Page', label: 'Open the page in a new tab', hint: '', keys: 'visit preview visitor', run: () => window.open(this.visitUrl(), '_blank', 'noopener') });
            cmds.push({ group: 'Page', label: 'Save now', hint: '', keys: 'store', run: () => { this._autoBlocked = false; this.saveBioPage(); } });
            cmds.push({ group: 'Page', label: this.autosave ? 'Turn autosave off' : 'Turn autosave on', hint: '', keys: 'auto save', run: () => this.toggleAutosave() });
            cmds.push({ group: 'Page', label: 'Sort blocks by clicks', hint: 'Most clicked first, inside each group', keys: 'order popular', run: () => { this.activeTab = 'links'; this.sortByClicks(); } });
            cmds.push({ group: 'Page', label: 'Select several blocks', hint: 'Show, hide, archive, move or delete together', keys: 'bulk', run: () => { this.activeTab = 'links'; if (!this.selectMode) this.toggleSelectMode(); } });
            cmds.push({ group: 'Page', label: 'Toggle dark mode', hint: '', keys: 'theme light night', run: () => document.querySelector('button[aria-label*="theme" i], button[aria-label*="dark" i], button[aria-label*="mode" i]')?.click() });
            (CONFIG.pages || []).filter(pg => pg.slug !== this.bioPage.slug).forEach(pg =>
                cmds.push({ group: 'Switch page', label: 'Edit ' + (pg.title || pg.slug), hint: '/b/' + pg.slug, keys: pg.slug, run: () => this.handleNavigation('/bio/' + encodeURIComponent(pg.slug) + '/edit') }));
            return cmds;
        },
        paletteResults() {
            const q = this.paletteQuery.trim().toLowerCase().split(/\s+/).filter(Boolean);
            const all = this.paletteCommands();
            return q.length ? all.filter(c => q.every(w => (c.label + ' ' + c.hint + ' ' + c.keys + ' ' + c.group).toLowerCase().includes(w))) : all.slice(0, 12);
        },
        paletteKey(e) {
            const n = this.paletteResults().length;
            if (e.key === 'ArrowDown') { e.preventDefault(); this.paletteIndex = (this.paletteIndex + 1) % Math.max(n, 1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); this.paletteIndex = (this.paletteIndex - 1 + Math.max(n, 1)) % Math.max(n, 1); }
            else if (e.key === 'Enter') { e.preventDefault(); this.runPalette(this.paletteResults()[this.paletteIndex]); }
            else if (e.key === 'Escape') { e.preventDefault(); this.closePalette(); }
        },
        runPalette(cmd) {
            if (!cmd) return;
            this.closePalette();
            this.$nextTick(() => cmd.run());
        },
        // ---- order by clicks, and move several blocks into a collection --------------------------------------
        _beforeSort: null,
        // Most clicked first inside each run of blocks; collections, dividers and headers stay where they are.
        sortByClicks() {
            this._beforeSort = this.blocks.map(b => b.id);
            const fixed = b => ['collection', 'divider', 'header'].includes(b.type);
            const out = [];
            let run = [];
            const flush = () => { out.push(...run.sort((a, b) => (b.click_count || 0) - (a.click_count || 0))); run = []; };
            this.blocks.forEach(b => { if (fixed(b)) { flush(); out.push(b); } else run.push(b); });
            flush();
            this.blocks.splice(0, this.blocks.length, ...out);
            this.blocks.forEach((b, i) => b.order = i);
            this._orderDirty = true; this.onModelChanged();
            this.announce('Blocks sorted by clicks');
            this.showNotification('Sorted by clicks. Undo is in the list header.', 'success');
        },
        undoSort() {
            if (!this._beforeSort) return;
            const byId = new Map(this.blocks.map(b => [b.id, b]));
            const restored = this._beforeSort.map(id => byId.get(id)).filter(Boolean);
            this.blocks.forEach(b => { if (!restored.includes(b)) restored.push(b); });
            this.blocks.splice(0, this.blocks.length, ...restored);
            this.blocks.forEach((b, i) => b.order = i);
            this._beforeSort = null;
            this._orderDirty = true; this.onModelChanged();
        },
        // The selected blocks go to the end of the chosen collection, in their current order.
        bulkMoveToCollection(collectionId) {
            const target = this.blocks.find(b => b.id === collectionId && b.type === 'collection');
            if (!target) return;
            const moving = this.blocks.filter(b => this.selectedIds.includes(b.id) && b.type !== 'collection' && b !== target);
            if (!moving.length) return;
            const rest = this.blocks.filter(b => !moving.includes(b));
            let at = rest.indexOf(target) + 1;
            while (at < rest.length && !['collection', 'divider'].includes(rest[at].type)) at++;
            rest.splice(at, 0, ...moving);
            this.blocks.splice(0, this.blocks.length, ...rest);
            this.blocks.forEach((b, i) => b.order = i);
            this._orderDirty = true; this.onModelChanged();
            this.setCollectionOpen(target, true);
            this.announce(moving.length + ' blocks moved to ' + this.getBlockDisplayTitle(target));
            this.selectedIds = [];
        },
        // Collections group what follows them until the next collection or divider: the same rule as the public page.
        // The list shows members indented, so dropping a block under a collection puts it inside.
        collectionOf(index) {
            let current = null;
            for (let i = 0; i <= index && i < this.blocks.length; i++) {
                const b = this.blocks[i];
                if (b.type === 'collection') { current = i === index ? null : b; continue; }
                if (b.type === 'divider') current = null;
            }
            return current;
        },
        collectionMembers(index) {
            const out = [];
            for (let i = index + 1; i < this.blocks.length; i++) {
                const b = this.blocks[i];
                if (b.type === 'collection' || b.type === 'divider') break;
                out.push(i);
            }
            return out;
        },
        isCollectionOpen(collection) {
            return !!collection && !!this.openCollections[collection.id];
        },
        toggleCollection(collection) {
            this.setCollectionOpen(collection, !this.isCollectionOpen(collection));
        },
        setCollectionOpen(collection, open) {
            if (!collection) return;
            this.openCollections = withCollection(this.openCollections, collection.id, open);
            saveOpenCollections(window.localStorage, this.openCollections);
        },
        // A member of a closed collection stays out of the list until the collection is opened.
        hiddenInCollection(index) {
            const owner = this.collectionOf(index);
            return !!owner && !this.isCollectionOpen(owner);
        },
        // After a block lands inside a closed collection (moved, dropped or added), open it so the block stays in sight.
        revealBlock(block) {
            const at = this.blocks.indexOf(block);
            if (at >= 0) this.setCollectionOpen(this.collectionOf(at), true);
        },
        // Moves a member to just above its collection, so it is no longer part of it.
        moveOutOfCollection(index) {
            const owner = this.collectionOf(index);
            const to = owner ? this.blocks.indexOf(owner) : -1;
            if (to < 0) return;
            const [moved] = this.blocks.splice(index, 1);
            this.blocks.splice(to, 0, moved);
            this.blocks.forEach((b, i) => b.order = i);
            this._orderDirty = true; this.onModelChanged();
            this.announce(`${this.getBlockDisplayTitle(moved)} moved out of ${this.getBlockDisplayTitle(owner)}`);
        },
        // Puts a divider after the collection's last member, so blocks added later start outside it.
        closeCollection(index) {
            const members = this.collectionMembers(index);
            const at = (members.length ? members[members.length - 1] : index) + 1;
            if (this.blocks[at]?.type === 'divider' || this.blocks[at]?.type === 'collection') return;
            const divider = { id: Date.now(), type: 'divider', title: '', url: '', content: '', thumbnail_url: null, is_active: true, order: at, brand: null, is_new: true, settings: null };
            this.blocks.splice(at, 0, divider);
            this.blocks.forEach((b, i) => b.order = i);
            this.markBlockDirty(divider.id);
            this._orderDirty = true; this.onModelChanged();
            this.announce(`${this.getBlockDisplayTitle(this.blocks[index])} closed with a divider`);
        },
        // Opens every closed collection that a move put another block into.
        revealTaken(before) {
            const ids = toReveal(before, Alpine.raw(this.blocks), this.openCollections);
            ids.forEach(id => this.setCollectionOpen({ id }, true));
        },
        moveBlock(index, step) {
            const before = [...Alpine.raw(this.blocks)], moved = this.blocks[index];
            const next = stepOver(before, index, step, this.openCollections);
            if (!next) return;
            this.blocks.splice(0, this.blocks.length, ...next);
            this.blocks.forEach((b, i) => b.order = i);
            const to = next.findIndex(b => b.id === moved.id);
            this.revealTaken(before);
            this._orderDirty = true; this.onModelChanged();
            this.announce(movedTo(this.getBlockDisplayTitle(moved), to + 1, this.blocks.length));
            this.$nextTick(() => document.querySelectorAll('#blocks-list .block-drag-handle')[to]?.focus());
        },
        moveSocial(index, step) {
            const list = this.bioPage.social_links || [];
            const to = index + step;
            if (to < 0 || to >= list.length) return;
            const [moved] = list.splice(index, 1);
            list.splice(to, 0, moved);
            this.announce(movedTo(this.platforms[moved.platform]?.name || moved.platform, to + 1, list.length));
            this.$nextTick(() => document.querySelectorAll('#socials-list .social-drag-handle')[to]?.focus());
        },
        cycleTab(step, absolute = false) {
            const tabs = ['profile', 'links', 'socials', 'appearance', 'settings'];
            // Arrow keys move from the focused tab, which may differ from the open one.
            const focused = document.activeElement?.id?.replace('editor-tab-', '');
            const current = tabs.indexOf(tabs.includes(focused) ? focused : this.activeTab);
            const next = absolute
                ? (step < 0 ? tabs.length - 1 : 0)
                : (current + step + tabs.length) % tabs.length;
            this.activeTab = tabs[next];
            this.$nextTick(() => document.getElementById('editor-tab-' + tabs[next])?.focus());
        },
        initSortable() {
            // Tabs use x-show, so the list containers exist for the editor's lifetime:
            // create each Sortable once and never destroy/re-create it after a drop.
            this.$nextTick(() => {
                const blocksEl = document.getElementById('blocks-list');
                if (blocksEl && !this.blocksSortable) {
                    this.blocksSortable = this.makeSortable(blocksEl, '.block-drag-handle', (ids) => {
                        const raw = Alpine.raw(this.blocks); // raw entries: the preview message cannot carry Alpine proxies
                        const dropped = orderByIds(raw, ids);
                        if (!dropped) return sameOrder(raw, ids) ? 'same' : this.dropRefused(blocksEl, raw, () => { this.blocks = [...raw]; });
                        const before = [...raw];
                        this.blocks = keepTogether(before, dropped, this._draggedId, this.openCollections);
                        this.blocks.forEach((b, i) => b.order = i);
                        this.$nextTick(() => this.revealTaken(before));
                        this._orderDirty = true; this.onModelChanged();
                        const moved = this.blocks.find(b => String(b.id) === String(this._draggedId));
                        if (moved) this.announce(movedTo(this.getBlockDisplayTitle(moved), this.blocks.indexOf(moved) + 1, this.blocks.length));
                    });
                }
                const socialsEl = document.getElementById('socials-list');
                if (socialsEl && !this.socialsSortable) {
                    this.socialsSortable = this.makeSortable(socialsEl, '.social-drag-handle', (ids) => {
                        const raw = Alpine.raw(this.bioPage.social_links || []);
                        const next = orderByIds(raw, ids, s => s?._uid);
                        if (!next) return sameOrder(raw, ids, s => s?._uid) ? 'same' : this.dropRefused(socialsEl, raw, () => { this.bioPage.social_links = [...raw]; }, s => s?._uid);
                        this.bioPage.social_links = next;
                    });
                }
            });
        },
        // One Sortable per list (blocks, socials). Each list element holds nothing but its <template x-for> and the
        // items, and every item carries data-id. After a drop the new order is read from those ids (drop-move.js),
        // the node goes back where Alpine left it and the array is reordered, so x-for moves the DOM from the data.
        // Nothing thrown here may escape: an exception inside Sortable's end event left it mid-drag and every later
        // drag and save was ignored until a reload.
        // A drop the data refused (the DOM and the data disagree): take out what the data does not know, render the list from
        // the data again and say so once, so the next drag works without a reload. Returns 'refused'.
        dropRefused(el, list, rerender, keyOf = (entry) => entry?.id) {
            dropStray(el, list, keyOf);
            rerender();
            console.warn('Reorder: the list did not match its data; it was refreshed.');
            this.showNotification((CONFIG.reorder || {}).refused || 'That move could not be applied. The list was refreshed; try again.', 'error');
            return 'refused';
        },
        makeSortable(el, handle, onDrop) {
            const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
            return Sortable.create(el, {
                draggable: '.block-item',
                handle,
                animation: reduced ? 0 : 150,
                ghostClass: 'block-ghost',
                chosenClass: 'block-chosen',
                // Pointer-based dragging behaves the same with mouse and touch and
                // avoids the browser's native drag image flicker.
                forceFallback: true,
                fallbackTolerance: 4,
                scroll: true,
                bubbleScroll: true,
                // The drag clone stays inside the list (no fallbackOnBody), so it keeps the editor's block styles.
                // Alpine must not initialise it outside its x-for scope: the list ignores DOM changes while dragging.
                onStart: (evt) => { el._x_ignoreMutationObserver = true; this._draggedId = evt.item?.dataset?.id; },
                onEnd: (evt) => {
                    const done = finishDrop(el, evt, onDrop);
                    if (done.error) console.error('Reorder failed:', done.error);
                    const dropped = this.blocks.find(b => String(b.id) === String(this._draggedId));
                    if (dropped) this.$nextTick(() => this.revealBlock(dropped));
                }
            });
        },
        debouncedSaveOrder() {
            clearTimeout(this._orderTimeout);
            this._orderTimeout = setTimeout(() => this.saveBlocksOrder(), 400);
        },
        // Preview
        sendPreviewUpdate() {
            if (!this.previewReady) return;
            const frame = this.$refs.previewFrame;
            if (!frame || !frame.contentWindow) return;
            try {
                // Read-only: postMessage copies the data itself, so no JSON round trip here.
                const bioPageData = Alpine.raw(this.bioPage);
                const blocksData = Alpine.raw(this.blocks);
                // Helper to format avatar URL
                const formatAvatarUrl = (url) => {
                    if (!url) return null;
                    if (url.startsWith('/storage/') || url.startsWith('http')) return url;
                    return '/storage/' + url;
                };
                const previewData = {
                        profile: {
                            displayName: bioPageData.title || 'Your Name',
                            bio: bioPageData.bio || '',
                            avatar: formatAvatarUrl(bioPageData.avatar_url),
                            avatarShape: bioPageData.avatar_shape || 'circle',
                            status: (bioPageData.status_text && (!bioPageData.status_until || new Date(bioPageData.status_until).getTime() > Date.now())) ? bioPageData.status_text : '',
                            badge: bioPageData.badge || null,
                            badgeColor: bioPageData.badge_color || '#3b82f6'
                        },
                        blocks: blocksData,
                        socials: {
                            position: bioPageData.social_icons_position === 'bottom_page' ? 'bottom' : 'top',
                            // Same rule as the public page: shown unless switched off, and only with a value.
                            items: (bioPageData.social_links || []).filter(s => s && ![false, 0, '0', 'false'].includes(s.enabled ?? s.is_active ?? true) && String(s.value || s.url || '').trim() !== '').map((s, i) => ({
                                id: i,
                                platform: s.platform,
                                url: s.value || s.url || ''
                            }))
                        },
                        design: {
                            // Avatar and header
                            avatarShape: bioPageData.avatar_shape || 'circle',
                            headerLayout: bioPageData.header_layout || 'classic',
                            coverImage: formatAvatarUrl(bioPageData.cover_image),
                            // Background
                            backgroundColor: bioPageData.background_type === 'solid' ? 
                                (bioPageData.background_value || bioPageData.background_color || '#f8fafc') : 
                                (bioPageData.background_color || '#f8fafc'),
                            backgroundType: bioPageData.background_type || 'solid',
                            backgroundGradient: bioPageData.background_type === 'gradient' ? 
                                (bioPageData.background_value || bioPageData.background_gradient) : null,
                            backgroundImage: bioPageData.background_type === 'image' ? 
                                (bioPageData.background_value && (bioPageData.background_value.startsWith('http') || bioPageData.background_value.startsWith('/storage/'))
                                    ? bioPageData.background_value 
                                    : (bioPageData.background_value && !bioPageData.background_value.startsWith('linear-gradient') && !bioPageData.background_value.startsWith('#')
                                        ? '/storage/' + bioPageData.background_value 
                                        : (bioPageData.background_image 
                                            ? (bioPageData.background_image.startsWith('http') || bioPageData.background_image.startsWith('/storage/') 
                                                ? bioPageData.background_image 
                                                : '/storage/' + bioPageData.background_image)
                                            : null))) 
                                : null,
                            // Typography
                            textColor: bioPageData.text_color || '#1e293b',
                            titleColor: bioPageData.title_color || bioPageData.text_color || CONFIG.defaults.title,
                            bioColor: bioPageData.bio_color || CONFIG.defaults.bio,
                            fontFamily: bioPageData.font_family || 'inter',
                            // Buttons
                            buttonBgColor: bioPageData.link_bg_color || bioPageData.button_bg_color || CONFIG.defaults.link_bg,
                            buttonTextColor: bioPageData.link_text_color || bioPageData.button_text_color || CONFIG.defaults.link_text,
                            buttonShape: bioPageData.block_shape || bioPageData.button_shape || 'rounded-sm',
                            buttonShadow: bioPageData.block_shadow || bioPageData.button_shadow || 'md',
                            // Animations
                            hoverEffect: bioPageData.hover_effect || 'none',
                            backgroundAnimation: bioPageData.background_animation || 'none',
                            // Theme
                            theme: bioPageData.theme || 'default'
                        },
                        settings: {
                            hideBranding: bioPageData.hide_branding || false,
                            fab: { type: bioPageData.fab_type || 'none', label: bioPageData.fab_label || '' }
                        }
                    };
                // Only the parts that changed since the last message go over: the preview then touches less of its page.
                this._pvLast ||= {};
                const data = {};
                for (const part of ['profile', 'blocks', 'socials', 'design', 'settings']) {
                    const json = JSON.stringify(previewData[part]);
                    if (json !== this._pvLast[part]) { this._pvLast[part] = json; data[part] = previewData[part]; }
                }
                if (!Object.keys(data).length) return;
                postToPreview(frame.contentWindow, { type: 'preview-update', data }, window.location.origin);
            } catch (e) {
                console.warn('Preview update failed:', e);
            }
        },
        refreshPreview() {
            const frame = this.$refs.previewFrame;
            if (frame) frame.src = frame.src;
        },
        onPreviewLoad() {
        },
        // Block Management
        addBlock(type) {
            this.linkInputMode = 'create';
            const newBlock = {
                id: Date.now(),
                type: type,
                title: this.getDefaultBlockTitle(type),
                url: '',
                content: '',
                thumbnail_url: null,
                is_active: true,
                order: this.blocks.length,
                brand: null,
                is_new: true, // Mark as new
                // Advanced block fields
                embed_url: '',
                countdown_date: '',
                countdown_label: '',
                map_address: '',
                map_zoom: 15,
                vcard_name: '',
                vcard_phone: '',
                vcard_email: '',
                vcard_company: '',
                faq_items: type === 'faq' ? [{ question: '', answer: '' }] : [],
                html_content: '',
                description: '',
                settings: type === 'pay' ? { pay: emptyPay(PAY_FORMATS) } : type === 'product' ? { price: '', currency: 'IDR', sold_out: false } : (type === 'collection' ? { layout: 'stack' } : (type === 'goal' ? { target: '', current: '', unit: '' } : (type === 'poll' ? { options: [{ text: '' }, { text: '' }] } : type === 'rss' ? { count: 5 } : type === 'form' ? { ask_name: true, ask_email: true, ask_phone: false, button: '', thanks: '', consent: '', retention_days: 90 } : type === 'app' ? { ios: '', android: '', web: '' } : (type === 'carousel' ? { images: [] } : null))))
            };
            this.blocks.push(newBlock);
            this.revealBlock(newBlock);
            if (['link', 'header', 'text', 'video', 'music', 'vcard', 'html', 'countdown', 'map', 'faq', 'youtube', 'spotify', 'soundcloud', 'code', 'image', 'product', 'collection', 'app', 'goal', 'audio', 'carousel', 'pdf', 'form', 'rss', 'poll', 'pay'].includes(type)) {
                this.editingBlock = JSON.parse(JSON.stringify(newBlock));
            }
            this.showAddBlockModal = false;
        },
        // The name a person knows a block by, for the block editor's header ("Edit YouTube video", not "youtube youtube").
        blockTypeName(type, brand) {
            const words = CONFIG.blockNames || {};
            if (brand && this.brands?.[brand]?.name) return (words.brand || ':brand link').replace(':brand', this.brands[brand].name);
            const name = ({
                link: 'link button', youtube: 'YouTube video', video: 'video', spotify: 'Spotify player', soundcloud: 'SoundCloud player',
                music: 'music player', text: 'text', image: 'picture', header: 'heading', divider: 'divider', spacer: 'space',
                vcard: 'contact card', html: 'custom HTML', countdown: 'countdown', map: 'map', faq: 'questions and answers',
                email: 'email button', code: 'code or coupon', product: 'product', collection: 'collection', app: 'app download',
                goal: 'goal bar', audio: 'audio file', carousel: 'picture carousel', pdf: 'PDF file', form: 'sign-up form',
                rss: 'latest posts', poll: 'poll', pay: 'payment', whatsapp: 'WhatsApp button (retired)',
            })[type] || 'block';
            return words.names?.[name] || name;
        },
        editTitle(block) {
            return ((CONFIG.blockNames || {}).edit || 'Edit :block').replace(':block', this.blockTypeName(block?.type, block?.brand));
        },
        collectionEnd(index) {
            const owner = this.collectionOf(index);
            return owner ? ((CONFIG.blockNames || {}).end || 'End of :collection').replace(':collection', this.getBlockDisplayTitle(owner)) : null;
        },
        // One line under the name: what the block does on the page.
        blockTypeHint(type) {
            const hint = ({
                link: 'A button that opens an address', youtube: 'Plays a YouTube video on your page', video: 'Plays a YouTube or Vimeo video on your page',
                spacer: 'Empty space between blocks', divider: 'A line between blocks; it also ends a collection',
                collection: 'Groups the blocks right below it', header: 'A title above a group of blocks',
            })[type] || '';
            return (CONFIG.blockNames || {}).hints?.[hint] || hint;
        },
        getDefaultBlockTitle(type) {
            const titles = {
                'header': 'Header',
                'text': 'Text Block',
                'video': 'Video',
                'music': 'Music',
                'vcard': 'Contact Card',
                'html': 'Custom HTML',
                'countdown': 'Countdown Timer',
                'map': 'Location',
                'faq': 'FAQ',
                'product': 'Product',
                'collection': 'Collection',
                'app': 'Get the app',
                'goal': 'Our goal',
                'audio': 'Listen',
                'carousel': 'Pictures',
                'pdf': 'Menu (PDF)',
                'form': 'Stay in touch',
                'rss': 'Latest posts',
                'poll': 'Quick poll',
                'pay': 'Pay me'
            };
            return titles[type] || '';
        },
        addBrandBlock(brandId) {
            this.linkInputMode = 'create';
            const brand = this.brands[brandId];
            const newBlock = {
                id: Date.now(),
                type: 'link',
                title: brand?.name || brandId,
                url: '',
                content: '',
                thumbnail_url: null,
                is_active: true,
                order: this.blocks.length,
                brand: brandId,
                is_new: true // Mark as new
            };
            this.blocks.push(newBlock);
            this.editingBlock = JSON.parse(JSON.stringify(newBlock));
            this.showAddBlockModal = false;
        },
        addDividerInstant() {
            const newBlock = {
                id: Date.now(),
                type: 'divider',
                title: 'Divider',
                url: '',
                content: '',
                thumbnail_url: null,
                is_active: true,
                order: this.blocks.length
            };
            this.blocks.push(newBlock);
            this.showNotification('Divider added!', 'success');
        },
        openLinkLibrary() {
            this.showLinkLibraryModal = true;
            this.fetchLibraryLinks();
        },
        async fetchLibraryLinks() {
            const asked = this.librarySearch;
            const turn = ++this.libraryTurn;
            this.libraryLoading = true;
            this.libraryError = '';
            try {
                const res = await fetch('/bio/links/search?query=' + encodeURIComponent(asked), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    cache: 'no-store',
                });
                const data = await res.json().catch(() => ({}));
                if (turn !== this.libraryTurn) return; // a newer search is on its way
                if (!res.ok) {
                    this.libraryLinks = [];
                    this.libraryError = data.message || (CONFIG.linkhop && CONFIG.linkhop.failed) || '';
                    return;
                }
                const rows = Array.isArray(data) ? data : (data.data || []);
                this.libraryLinks = rows;
            } catch (err) {
                if (turn !== this.libraryTurn) return;
                this.libraryLinks = [];
                this.libraryError = (CONFIG.linkhop && CONFIG.linkhop.failed) || '';
            } finally {
                if (turn === this.libraryTurn) this.libraryLoading = false;
            }
        },
        selectLibraryLink(link) {
            if (this.editingBlock) {
                this.editingBlock.url = link.short_url;
                this.editingBlock.title = this.editingBlock.title || link.title;
                this.editingBlock._urlError = null;
                // Clear search results
                this.librarySearch = '';
                this.libraryLinks = [];
            }
            this.showLinkLibraryModal = false;
        },
        // "Shorten this URL" can be offered: a plain web address that is not a brand link, not ours and not a HOP app.
        canShortenEditing() {
            const b = this.editingBlock;
            if (!b || b.type !== 'link' || b.brand || b._shortened) return false;
            const url = String(b.url || '').trim();
            if (!/^https?:\/\//i.test(url)) return false;
            try {
                const host = new URL(url).hostname.toLowerCase();
                return host !== window.location.host.toLowerCase() && !this.isFamilyUrl(url);
            } catch (e) {
                return false;
            }
        },
        // Asks LinkHop for a short link of the address in the form, on request only; Undo brings the long address back.
        async shortenEditingUrl() {
            if (!this.editingBlock || this.shortening) return;
            let url = String(this.editingBlock.url || '').trim();
            if (!/^[a-z][a-z0-9+.\-]*:/i.test(url)) url = 'https://' + url;
            this.shortening = true;
            try {
                const response = await fetch('/api/bio/shorten', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' },
                    body: JSON.stringify({ url, title: this.editingBlock.title })
                });
                const data = await response.json().catch(() => ({}));
                if (response.ok && data.short_url) {
                    this.editingBlock._longUrl = url;
                    this.editingBlock._shortened = true;
                    this.editingBlock.url = data.short_url;
                    this.editingBlock._urlError = null;
                    this.showNotification(`Short link ready: ${data.short_url}`, 'success');
                } else if (response.status === 422) {
                    this.editingBlock._urlError = data.message || 'This URL is not allowed.';
                    this.showNotification(this.editingBlock._urlError, 'error');
                } else {
                    this.showNotification(data.message || 'The shortener could not make a short link right now. Your original URL was kept.', 'info');
                }
            } catch (e) {
                this.showNotification('The shortener could not be reached. Your original URL was kept.', 'info');
            } finally {
                this.shortening = false;
            }
        },
        undoShortenEditing() {
            if (!this.editingBlock || !this.editingBlock._longUrl) return;
            this.editingBlock.url = this.editingBlock._longUrl;
            delete this.editingBlock._longUrl;
            this.editingBlock._shortened = false;
        },
        // "Back" in the form of a block that is not added yet (and in the Text and Image forms): drop it and return to
        // the list of kinds, so a wrong pick costs one click instead of closing and reopening "Add block".
        backToAddBlock() {
            if (this.editingBlock?.is_new) this.closeBlockEditor();
            this.showTextEditor = false;
            this.textEditorBlock = null;
            this.showImageUploader = false;
            this.showAddBlockModal = true;
        },
        get textEditorIsNew() {
            return !!this.textEditorBlock && !this.blocks.some(b => b.id === this.textEditorBlock.id);
        },
        closeBlockEditor() {
            if (this.editingBlock) {
                const index = this.blocks.findIndex(b => b.id === this.editingBlock.id);
                if (index !== -1) {
                    // If it's marked as new, remove it
                    if (this.blocks[index].is_new) {
                        this.blocks.splice(index, 1);
                    }
                }
            }
            this.editingBlock = null;
        },
        // A refused form stays open and shows the section that holds what has to be fixed (every check below is about
        // the content, except the schedule's).
        async saveEditingBlock() {
            await this.saveEditingBlockChecked();
            if (this.editingBlock && this.blockTab !== 'schedule') this.blockTab = 'content';
        },
        async saveEditingBlockChecked() {
            if (!this.editingBlock) return;
            const b = this.editingBlock;
            if (b.publish_at && b.expire_at && new Date(b.expire_at).getTime() <= new Date(b.publish_at).getTime()) {
                this.blockTab = 'schedule';
                this.showNotification((CONFIG.ui || {}).scheduleOrder || 'The end time must be after the time it goes live.', 'error');
                return;
            }
            if (this.editingBlock.type === 'link') {
                if (!this.editingBlock.title || !String(this.editingBlock.title).trim()) {
                    this.showNotification('Title is required', 'error');
                    return;
                }
                this.processUrl(this.editingBlock, true);
                let urlToCheck = String(this.editingBlock.url || '').trim();
                if (!urlToCheck) {
                    this.showNotification('URL is required', 'error');
                    return;
                }
                if (!/^[a-z][a-z0-9+.\-]*:/i.test(urlToCheck)) {
                    urlToCheck = 'https://' + urlToCheck;
                }
                this.editingBlock.url = urlToCheck;
                // The address is saved as typed. A short link is made only by the "Shorten this URL" button
                // (shortenEditingUrl): saving used to shorten every edit, even a title change, and that made a
                // new LinkHop link each time without asking.
                if (this.editingBlock.brand && !this.validateBrandUrl(this.editingBlock)) {
                    const brandName = this.brands[this.editingBlock.brand]?.name || this.editingBlock.brand;
                    this.showNotification(`URL doesn't match ${brandName}. Please enter a valid ${brandName} URL.`, 'error');
                    return;
                }
            }
            if (this.editingBlock.type === 'app' && isDeadButton(this.editingBlock)) {
                this.showNotification((CONFIG.ui || {}).needsAddress || 'Add an address first. A button without one opens nothing.', 'error');
                return;
            }
            if (this.editingBlock.type === 'youtube') {
                if (!this.editingBlock.embed_url || !this.editingBlock.embed_url.trim()) {
                    this.showNotification('YouTube URL is required', 'error');
                    return;
                }
                if (!this.editingBlock.embed_url.match(/youtube\.com|youtu\.be/i)) {
                    this.showNotification('Please enter a valid YouTube URL', 'error');
                    return;
                }
            }
            if (this.editingBlock.type === 'spotify') {
                if (!this.editingBlock.embed_url || !this.editingBlock.embed_url.trim()) {
                    this.showNotification('Spotify URL is required', 'error');
                    return;
                }
                if (!this.editingBlock.embed_url.match(/spotify\.com/i)) {
                    this.showNotification('Please enter a valid Spotify URL', 'error');
                    return;
                }
            }
            if (this.editingBlock.type === 'soundcloud') {
                if (!this.editingBlock.embed_url || !this.editingBlock.embed_url.trim()) {
                    this.showNotification('SoundCloud URL is required', 'error');
                    return;
                }
                if (!this.editingBlock.embed_url.match(/soundcloud\.com/i)) {
                    this.showNotification('Please enter a valid SoundCloud URL', 'error');
                    return;
                }
            }
            if (this.editingBlock.type === 'music') {
                const words = CONFIG.ui || {};
                if (!this.editingBlock.embed_url || !this.editingBlock.embed_url.trim()) {
                    this.showNotification(words.musicRequired || 'Music URL is required', 'error');
                    return;
                }
                if (!this.editingBlock.embed_url.match(/(spotify|soundcloud|music.apple|music.youtube).com/i)) {
                    this.showNotification(words.musicInvalid || 'Please enter a Spotify, SoundCloud, Apple Music or YouTube Music URL', 'error');
                    return;
                }
            }
            if (this.editingBlock.type === 'map') {
                if (!this.editingBlock.map_address || !this.editingBlock.map_address.trim()) {
                    this.showNotification('Address is required for map block', 'error');
                    return;
                }
            }
            if (this.editingBlock.type === 'countdown') {
                if (!this.editingBlock.countdown_date) {
                    this.showNotification('Target date is required for countdown', 'error');
                    return;
                }
            }
            if (this.editingBlock.type === 'header' && (!this.editingBlock.title || !this.editingBlock.title.trim())) {
                this.showNotification('Header title is required', 'error');
                return;
            }
            if (this.editingBlock.type === 'faq') {
                // Rows without a question are dropped; the block needs at least one to show anything.
                const items = (this.editingBlock.faq_items || [])
                    .map(it => ({ question: String(it.question || '').trim(), answer: String(it.answer || '').trim() }))
                    .filter(it => it.question);
                if (!items.length) {
                    this.showNotification('Add at least one question', 'error');
                    return;
                }
                this.editingBlock.faq_items = items;
            }
            if (this.editingBlock.type === 'pay') {
                // The module checks every field; the first problem is shown under its field and nothing is saved.
                const pay = this.editingBlock.settings?.pay;
                const r = pay ? payCheck(pay, PAY_FORMATS) : { ok: false, code: 'unknown_format' };
                this.payAttempted = true;
                if (!r.ok) {
                    const m = CONFIG.pay?.msgs || {};
                    this.showNotification(m[r.code] || m.other || 'Check the payment details', 'error');
                    return;
                }
                this.payAttempted = false;
            }
            const index = this.blocks.findIndex(b => b.id === this.editingBlock.id);
            if (index !== -1) {
                // A plain deep copy: spreading the proxy kept nested settings (variants, numbers, faq) reactive,
                // and a proxy cannot be posted to the preview frame (DataCloneError).
                const updatedBlock = JSON.parse(JSON.stringify(Alpine.raw(this.editingBlock)));
                delete updatedBlock.is_new; // Remove new flag
                this.blocks[index] = updatedBlock;
                // Mark block as dirty so it gets saved
                this.markBlockDirty(updatedBlock.id);
            }
            this.editingBlock = null;
        },
        // Why a block is off and cannot be switched on by its owner; null when nothing stands on it.
        heldReason(block) { return (block && this.moderation.blocks[block.id]) || null; },
        toggleBlock(index) {
            if (this.heldReason(this.blocks[index])) return;
            this.blocks[index].is_active = !this.blocks[index].is_active;
            this.markBlockDirty(this.blocks[index].id);
        },
        // Social Icons - Step 1: Select platform
        selectSocialPlatform(platformId) {
            if (!this.bioPage.social_links) {
                this.bioPage.social_links = [];
            }
            if (this.bioPage.social_links.length >= (CONFIG.socialMax || 5)) {
                this.showNotification(`Maximum ${CONFIG.socialMax || 5} social icons allowed`, 'error');
                return;
            }
            // Create temporary social object for editing
            this.editingSocial = {
                platform: platformId,
                value: '',
                enabled: true
            };
            this.showSocialPicker = false;
            this.socialSearch = '';
            this.showSocialEditor = true;
        },
        // Social Icons - Step 2: Save the social link
        saveSocialEdit() {
            if (!this.editingSocial?.value?.trim()) {
                this.showNotification('Please enter a username or URL', 'error');
                return;
            }
            if (!this.bioPage.social_links) {
                this.bioPage.social_links = [];
            }
            this.bioPage.social_links.push({
                _uid: this.uid(),
                platform: this.editingSocial.platform,
                value: this.editingSocial.value.trim(),
                enabled: true
            });
            this.showSocialEditor = false;
            this.editingSocial = null;
            this.showNotification('Social icon added!', 'success');
        },
        // Social Icons - Cancel editing
        cancelSocialEdit() {
            this.showSocialEditor = false;
            this.editingSocial = null;
        },
        // Legacy addSocial for backwards compatibility
        addSocial(platformId) {
            this.selectSocialPlatform(platformId);
        },
        removeSocial(index) {
            this.bioPage.social_links.splice(index, 1);
        },
        get filteredPlatforms() {
            const search = (this.socialSearch || '').toLowerCase();
            if (!this.platforms) return {};
            if (!search) return this.platforms;
            return Object.fromEntries(
                Object.entries(this.platforms).filter(([key, val]) => 
                    (val.name && val.name.toLowerCase().includes(search)) || key.includes(search)
                )
            );
        },
        async uploadAvatar(event) {
            const file = event.target.files[0];
            if (!file) return;
            if (tooBig(file, 'avatar')) {
                this.showNotification(tooBig(file, 'avatar'), 'error');
                event.target.value = '';
                return;
            }
            // Validate file type
            if (!file.type.startsWith('image/') || isSvg(file)) {
                this.showNotification(isSvg(file) ? RASTER_ONLY() : 'Please select an image file', 'error');
                event.target.value = '';
                return;
            }
            // The avatar changes the page revision too. Keep it in the same
            // save lane so the following page save cannot use an older token.
            if (this._saveInFlight) {
                this.showNotification('Please wait for the current save, then upload the avatar.', 'info');
                event.target.value = '';
                return;
            }
            this._saveInFlight = true;
            const formData = new FormData();
            formData.append('avatar', file);
            this.showNotification('Uploading avatar...', 'info');
            await fetch(bioEditorUrl('/upload-avatar'), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrf(),
                    'Accept': 'application/json'
                },
                body: formData
            })
            .then(res => {
                if (!res.ok) {
                    // a refused upload may answer with a page, not JSON (413 from the web server)
                    return res.json().catch(() => ({})).then(data => {
                        throw new Error(uploadError(data, 'avatar', res.status));
                    });
                }
                return res.json();
            })
            .then(data => {
                if (data.avatar_url) {
                    // Store just the path without /storage/ prefix for consistency
                    const avatarPath = data.avatar_url.replace('/storage/', '');
                    this.bioPage.avatar_url = avatarPath;
                    this._pageSnap.avatar_url = JSON.stringify(avatarPath); // the server already has it
                    this.noteRevision(data.page_updated_at);
                    this.showNotification('Avatar uploaded!', 'success');
                } else if (data.success === false) {
                    throw new Error(data.message || 'Upload failed');
                }
            })
            .catch(err => {
                console.error('Avatar upload error:', err);
                this.showNotification('Failed to upload: ' + err.message, 'error');
            })
            .finally(() => {
                event.target.value = '';
                this._saveInFlight = false;
                if (this._saveQueued) {
                    this._saveQueued = false;
                    this.saveBioPage();
                }
            });
        },
        // Product settings are replaced as a whole so Alpine sees the change (same pattern as the price field).
        setProductSetting(key, value) {
            // Plain copies only: a reactive proxy inside settings cannot be posted to the preview frame.
            const plain = value && typeof value === 'object' ? JSON.parse(JSON.stringify(value)) : value;
            this.editingBlock.settings = Object.assign({}, JSON.parse(JSON.stringify(this.editingBlock.settings || {})), { [key]: plain });
        },
        // Receive-payment block: the formats are the vendored module's own list; a check is the module's own build().
        payAttempted: false,
        payFormatList() { return Object.entries(PAY_FORMATS).map(([id, d]) => [id, d.name + (d.country ? ' (' + d.country + ')' : '')]); },
        payDef() { return PAY_FORMATS[this.editingBlock?.settings?.pay?.format] || PAY_FORMATS[Object.keys(PAY_FORMATS)[0]]; },
        payT(text) { return (CONFIG.pay?.labels || {})[text] || text; },
        payField(key) { return this.editingBlock?.settings?.pay?.fields?.[key] ?? ''; },
        payCurrency() { const d = this.payDef(); return this.payField('currency') || (d.currencies || [])[0] || ''; },
        setPay(patch) {
            const pay = JSON.parse(JSON.stringify(Alpine.raw(this.editingBlock.settings?.pay || emptyPay(PAY_FORMATS))));
            this.setProductSetting('pay', Object.assign(pay, patch(pay) || pay));
        },
        setPayFormat(id) { if (PAY_FORMATS[id]) { const keep = this.editingBlock.settings.pay; this.setProductSetting('pay', Object.assign(emptyPay(PAY_FORMATS, id), { amount: keep.amount || '', note: keep.note || '', open_amount: !!keep.open_amount })); } },
        setPayField(key, value) { this.setPay((p) => { p.fields = Object.assign({}, p.fields, { [key]: value }); return p; }); },
        setPayTop(key, value) { this.setPay((p) => { p[key] = value; if (key === 'amount' && String(value).trim() !== '') p.open_amount = false; return p; }); },
        // More decimals than the currency has: the code holds the rounded amount, so say which one.
        payRounded() {
            const pay = this.editingBlock?.settings?.pay;
            const r = pay && String(pay.amount || '').trim() !== '' ? payCheck(pay, PAY_FORMATS) : null;
            return r?.ok && r.warnings.includes('amount_rounded') ? (CONFIG.pay?.rounded || '') + ' ' + r.display.amount + ' ' + r.display.currency : '';
        },
        // The message under a field: only for what the member has typed (or after a save attempt), so an empty form is not red.
        payError(field) {
            const pay = this.editingBlock?.settings?.pay;
            if (!pay) return '';
            const r = payCheck(pay, PAY_FORMATS);
            if (r.ok || r.field !== field) return '';
            const typed = field === 'amount' ? String(pay.amount || '').trim() !== '' : String((pay.fields || {})[field] ?? '').trim() !== '';
            if (!typed && !this.payAttempted) return '';
            const m = CONFIG.pay?.msgs || {};
            return m[r.code] || m.other || '';
        },
        // App block: does the website address belong to an app the page can open on a phone? (the server knows the list)
        appHint: '',
        _appHintTimer: null,
        appHintCheck(url) {
            clearTimeout(this._appHintTimer);
            const v = String(url || '').trim();
            if (!/^https:\/\//i.test(v)) { this.appHint = ''; return; }
            this._appHintTimer = setTimeout(async () => {
                try {
                    const res = await fetch(bioEditorUrl('/links/app-hint'), { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' }, body: JSON.stringify({ url: v }) });
                    this.appHint = res.ok ? ((await res.json()).app || '') : '';
                } catch (e) { this.appHint = ''; }
            }, 350);
        },
        productFetch: { busy: false, ok: false, message: '' },
        // Reads the shop page's public tags and fills only what is still empty; the shop may refuse, and then you type it.
        async fillProductFromAddress() {
            const b = this.editingBlock;
            if (!b || !b.url) return;
            this.productFetch = { busy: true, ok: false, message: '' };
            try {
                const res = await fetch(bioEditorUrl('/links/fetch-meta'), { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' }, body: JSON.stringify({ url: b.url }) });
                const d = await res.json().catch(() => ({}));
                if (!res.ok || !d.success) throw new Error(d.message || 'The shop did not answer. Type the details yourself.');
                const filled = [];
                if (d.title && !String(b.title || '').trim()) { b.title = d.title; filled.push('name'); }
                if (d.description && !String(b.description || '').trim()) { b.description = d.description; filled.push('description'); }
                if (d.thumbnail_url && !b.thumbnail_url) { b.thumbnail_url = d.thumbnail_url; b.content = d.thumbnail_url; filled.push('picture'); }
                if (d.price != null && !String(b.settings?.price ?? '').trim()) { this.setProductSetting('price', String(d.price)); if (d.currency) this.setProductSetting('currency', d.currency); filled.push('price'); }
                this.productFetch = { busy: false, ok: true, message: filled.length ? 'Filled: ' + filled.join(', ') + '. Check them before you save.' : 'Nothing new to fill: the fields already have values.' };
            } catch (e) {
                this.productFetch = { busy: false, ok: false, message: e.message };
            }
        },
        pollResults: null,
        async loadPollResults() {
            this.pollResults = null;
            if (!this.editingBlock || this.editingBlock.id >= 1000000000) return;
            try {
                const res = await fetch(bioEditorUrl('/links/' + this.editingBlock.id + '/poll'), { headers: { 'Accept': 'application/json' } });
                if (res.ok) this.pollResults = await res.json();
            } catch (e) { /* the form still works without counts */ }
        },
        async resetPoll(event) {
            if (!(await confirmDialog({ ...say('resetPoll'), danger: true, anchor: event?.currentTarget }))) return;
            const res = await fetch(bioEditorUrl('/links/' + this.editingBlock.id + '/poll'), { method: 'DELETE', headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' } });
            if (res.ok) { await this.loadPollResults(); this.showNotification('Votes deleted', 'success'); } else { this.showNotification('Could not delete the votes', 'error'); }
        },
        addPollOption() {
            this.setProductSetting('options', [...(this.editingBlock.settings?.options || []), { text: '' }]);
        },
        removePollOption(i) {
            this.setProductSetting('options', (this.editingBlock.settings?.options || []).filter((_, k) => k !== i));
        },
        setPollOption(i, value) {
            this.setProductSetting('options', (this.editingBlock.settings?.options || []).map((o, k) => k === i ? { text: value } : o));
        },
        async deleteLeads(event) {
            if (!(await confirmDialog({ ...say('deleteLeads'), danger: true, anchor: event?.currentTarget }))) return;
            try {
                const res = await fetch(bioEditorUrl('/links/' + this.editingBlock.id + '/leads'), { method: 'DELETE', headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('Could not delete the entries');
                this.editingBlock.leads_count = 0;
                const b = this.blocks.find(x => x.id === this.editingBlock.id);
                if (b) b.leads_count = 0;
                this.showNotification('Entries deleted', 'success');
            } catch (e) { this.showNotification(e.message, 'error'); }
        },
        addRule() {
            this.setProductSetting('rules', [...(this.editingBlock.settings?.rules || []), { country: '', device: 'any', os: 'any', from: '', to: '', url: '' }]);
        },
        removeRule(i) {
            this.setProductSetting('rules', (this.editingBlock.settings?.rules || []).filter((_, k) => k !== i));
        },
        setRule(i, key, value) {
            const before = this.editingBlock.settings || {};
            this.setProductSetting('rules', (before.rules || []).map((r, k) => k === i ? Object.assign({}, r, { [key]: value }) : r));
            const zone = zoneToStore(before, this.editingBlock.settings);
            if (zone) this.setProductSetting('rules_timezone', zone);
        },
        // The zone the hours are read in (rule-zone.js)
        ruleHours() { return hasHours(this.editingBlock?.settings); },
        ruleZone() { return zoneOf(this.editingBlock?.settings, CONFIG.rulesZone); },
        ruleZones() { return zoneList(this.ruleZone(), browserZone()); },
        // FAQ block: a list of question/answer pairs, edited as plain copies like the WhatsApp numbers.
        addFaqItem() {
            this.editingBlock.faq_items = [...(this.editingBlock.faq_items || []), { question: '', answer: '' }];
        },
        removeFaqItem(i) {
            this.editingBlock.faq_items = (this.editingBlock.faq_items || []).filter((_, k) => k !== i);
        },
        setFaqItem(i, key, value) {
            this.editingBlock.faq_items = (this.editingBlock.faq_items || []).map((item, k) => k === i ? Object.assign({}, item, { [key]: value }) : item);
        },
        // Audio clip / PDF: uploaded to bio-audio/ or bio-files/; the block keeps the /storage address in content.
        uploadBlockMedia(event) {
            const file = event.target.files[0];
            if (!file) return;
            const kind = this.editingBlock?.type === 'pdf' ? 'pdf' : 'audio';
            if (tooBig(file, kind)) { this.showNotification(tooBig(file, kind), 'error'); event.target.value = ''; return; }
            const formData = new FormData();
            formData.append('file', file);
            formData.append('_token', csrf());
            fetch(bioEditorUrl('/upload-media'), { method: 'POST', headers: { 'Accept': 'application/json' }, body: formData })
            .then(async res => ({ ok: res.ok, status: res.status, data: await res.json().catch(() => ({})) }))
            .then(({ ok, status, data }) => {
                if (ok && data.url) {
                    this.editingBlock.content = data.url;
                    this.showNotification('Uploaded!', 'success');
                } else {
                    throw new Error(uploadError(data, 'file', status));
                }
            })
            .catch(error => this.showNotification(error.message || 'Failed to upload', 'error'));
            event.target.value = '';
        },
        // Carousel pictures: the same image upload as thumbnails, up to 10.
        uploadCarouselImage(event) {
            const files = Array.from(event.target.files || []).slice(0, 10 - (this.editingBlock.settings?.images || []).length);
            event.target.value = '';
            files.forEach(file => {
                if (isSvg(file) || tooBig(file, 'image')) { this.showNotification(isSvg(file) ? RASTER_ONLY() : tooBig(file, 'image'), 'error'); return; }
                const formData = new FormData();
                formData.append('image', file);
                formData.append('_token', csrf());
                fetch(bioEditorUrl('/upload-image'), { method: 'POST', headers: { 'Accept': 'application/json' }, body: formData })
                .then(async res => ({ status: res.status, data: await res.json().catch(() => ({})) }))
                .then(({ status, data }) => {
                    if (!data.success || !data.url) throw new Error(uploadError(data, 'image', status));
                    this.setProductSetting('images', [...(this.editingBlock.settings?.images || []), { url: data.url, caption: '' }]);
                })
                .catch(error => this.showNotification(error.message || 'Failed to upload', 'error'));
            });
        },
        removeCarouselImage(i) {
            this.setProductSetting('images', (this.editingBlock.settings?.images || []).filter((_, k) => k !== i));
        },
        setCarouselCaption(i, value) {
            this.setProductSetting('images', (this.editingBlock.settings?.images || []).map((img, k) => k === i ? Object.assign({}, img, { caption: value }) : img));
        },
        // A button without an address is not on the page: the list says so.
        isDeadButton,
        // 'scheduled' before publish_at, 'expired' after expire_at, null when live (same rule as the server).
        scheduleState(block) {
            const now = Date.now();
            if (block?.publish_at && new Date(block.publish_at).getTime() > now) return 'scheduled';
            if (block?.expire_at && new Date(block.expire_at).getTime() <= now) return 'expired';
            return null;
        },
        addVariant() {
            const variants = [...(this.editingBlock.settings?.variants || []), { name: '', price: '', stock: '', url: '' }];
            this.setProductSetting('variants', variants);
        },
        removeVariant(i) {
            this.setProductSetting('variants', (this.editingBlock.settings?.variants || []).filter((_, k) => k !== i));
        },
        setVariant(i, key, value) {
            const variants = (this.editingBlock.settings?.variants || []).map((v, k) => k === i ? Object.assign({}, v, { [key]: value }) : v);
            this.setProductSetting('variants', variants);
        },
        // Button colours live in link_* (and the older button_* pair); a custom colour means the Default theme.
        setButtonColor(which, value) {
            if (which === 'bg') { this.bioPage.link_bg_color = value; this.bioPage.button_bg_color = value; }
            else { this.bioPage.link_text_color = value; this.bioPage.button_text_color = value; }
            if (this.bioPage.theme !== 'default') this.bioPage.theme = 'default';
        },
        // Share picture and favicon: stored like the cover, as a path on the public disk.
        uploadPageImage(field, event) {
            const file = event.target.files[0];
            if (!file) return;
            if (isSvg(file) || tooBig(file, 'image')) { this.showNotification(isSvg(file) ? RASTER_ONLY() : tooBig(file, 'image'), 'error'); event.target.value = ''; return; }
            const formData = new FormData();
            formData.append('image', file);
            formData.append('_token', csrf());
            if (field === 'favicon') formData.append('format', 'png');
            // Accept: JSON, so a refused file answers 422 with its reason instead of a redirect page.
            fetch(bioEditorUrl('/upload-image'), { method: 'POST', headers: { 'Accept': 'application/json' }, body: formData })
            .then(async res => ({ status: res.status, data: await res.json().catch(() => ({})) }))
            .then(({ status, data }) => {
                if (data.success && data.path) {
                    this.bioPage[field] = data.path;
                    this.showNotification('Uploaded!', 'success');
                } else {
                    throw new Error(uploadError(data, 'image', status));
                }
            })
            .catch(error => this.showNotification(error.message || 'Failed to upload', 'error'));
            event.target.value = '';
        },
        pageImageUrl(path) {
            if (!path) return '';
            return path.startsWith('/') || path.startsWith('http') ? path : '/storage/' + path;
        },
        uploadCoverImage(event) {
            const file = event.target.files[0];
            if (!file) return;
            if (isSvg(file) || tooBig(file, 'image')) { this.showNotification(isSvg(file) ? RASTER_ONLY() : tooBig(file, 'image'), 'error'); event.target.value = ''; return; }
            const formData = new FormData();
            formData.append('image', file);
            formData.append('_token', csrf());
            fetch(bioEditorUrl('/upload-image'), { method: 'POST', headers: { 'Accept': 'application/json' }, body: formData })
            .then(async res => ({ status: res.status, data: await res.json().catch(() => ({})) }))
            .then(({ status, data }) => {
                if (data.success && data.path) {
                    this.bioPage.cover_image = data.path;
                    this.showNotification('Cover uploaded!', 'success');
                } else {
                    throw new Error(uploadError(data, 'image', status));
                }
            })
            .catch(error => this.showNotification(error.message || 'Failed to upload', 'error'));
            event.target.value = '';
        },
        uploadBackgroundImage(event) {
            const file = event.target.files[0];
            if (!file) return;
            if (isSvg(file) || tooBig(file, 'image')) { this.showNotification(isSvg(file) ? RASTER_ONLY() : tooBig(file, 'image'), 'error'); event.target.value = ''; return; }
            const formData = new FormData();
            formData.append('image', file);
            formData.append('_token', csrf());
            fetch(bioEditorUrl('/upload-image'), {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: formData
            })
            .then(async res => ({ status: res.status, data: await res.json().catch(() => ({})) }))
            .then(({ status, data }) => {
                if (data.success && data.url) {
                    this.bioPage.background_image = data.path || data.image_url;
                    this.bioPage.background_value = data.url;
                    this.bioPage.background_type = 'image';
                    this.showNotification('Background uploaded!', 'success');
                } else {
                    throw new Error(uploadError(data, 'image', status));
                }
            })
            .catch(error => this.showNotification(error.message || 'Failed to upload', 'error'));
            event.target.value = '';
        },
        applyTheme(themeId) {
            this.bioPage.theme = themeId;
            const theme = this.themes[themeId];
            if (theme) {
                const isGradient = theme.background.includes('gradient');
                this.bioPage.background_type = isGradient ? 'gradient' : 'solid';
                if (isGradient) {
                    this.bioPage.background_value = theme.background;
                    this.bioPage.background_gradient = theme.background;
                } else {
                    this.bioPage.background_value = theme.background;
                    this.bioPage.background_color = theme.background;
                }
                this.bioPage.title_color = theme.text;
                this.bioPage.bio_color = theme.bio;
                this.bioPage.link_bg_color = theme.link_bg;
                this.bioPage.button_bg_color = theme.link_bg;
                this.bioPage.link_text_color = theme.link_text || theme.text;
                this.bioPage.button_text_color = theme.link_text || theme.text;
                this.resetBlockColors();
            }
        },
        // Clear per-block button colours so the theme applies (live blocks, not the stale page copy).
        resetBlockColors() {
            this.blocks.forEach(block => {
                if (block.type === 'link' && (block.btn_bg_color || block.btn_text_color || block.btn_border_color)) {
                    block.btn_bg_color = null;
                    block.btn_text_color = null;
                    block.btn_border_color = null;
                    this.markBlockDirty(block.id);
                }
            });
        },
        /**
         * Copy style from a theme to the Default theme (custom mode)
         * @param {string} themeId Source theme ID
         * @param {string} what What to copy: 'button', 'background', or 'all'
         */
        copyThemeStyle(themeId, what) {
            const theme = this.themes[themeId];
            if (!theme) {
                this.showNotification('Theme not found', 'error');
                return;
            }
            // Switch to Default theme first
            this.bioPage.theme = 'default';
            if (what === 'button' || what === 'all') {
                // Copy button colors
                this.bioPage.link_bg_color = theme.link_bg;
                this.bioPage.button_bg_color = theme.link_bg;
                this.bioPage.link_text_color = theme.link_text || theme.text;
                this.bioPage.button_text_color = theme.link_text || theme.text;
                // Also copy text colors for consistency
                this.bioPage.title_color = theme.text;
                this.bioPage.bio_color = theme.bio;
                this.resetBlockColors();
            }
            if (what === 'background' || what === 'all') {
                // Copy background
                const isGradient = theme.background.includes('gradient');
                this.bioPage.background_type = isGradient ? 'gradient' : 'solid';
                if (isGradient) {
                    this.bioPage.background_value = theme.background;
                    this.bioPage.background_gradient = theme.background;
                } else {
                    this.bioPage.background_value = theme.background;
                    this.bioPage.background_color = theme.background;
                }
            }
            const whatLabel = what === 'button' ? 'Button style' : what === 'background' ? 'Background' : 'Style';
            this.showNotification(`${whatLabel} copied from ${theme.name}!`, 'success');
        },
        // Deletes blocks removed in the editor. Failed ids stay queued for the next save (M3).
        async processDeletions() {
            if (this.deletedBlockIds.length === 0) return 0;
            const results = await Promise.all(this.deletedBlockIds.map(id =>
                this.deleteBlockFromServer(id).then(() => null, () => id)
            ));
            this.deletedBlockIds = results.filter(id => id !== null);
            return this.deletedBlockIds.length;
        },
        // Countdown targets are saved as an exact moment (UTC), not a wall-clock time (M13).
        toLocalInput(value) {
            const d = value ? new Date(value) : null;
            if (!d || isNaN(d)) return '';
            const p = n => String(n).padStart(2, '0');
            return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
        },
        fromLocalInput(value) {
            const d = value ? new Date(value) : null;
            return d && !isNaN(d) ? d.toISOString() : '';
        },
        noteRevision(updatedAt) {
            if (updatedAt && (!this._baseUpdatedAt || new Date(updatedAt) >= new Date(this._baseUpdatedAt))) {
                this._baseUpdatedAt = updatedAt;
            }
        },
        // Saves what changed, in one pass: the page fields that differ, then block creates/updates/deletes in
        // parallel, then the order once. One save at a time; edits made meanwhile are saved by the next pass.
        async saveBioPage() {
            if (this._saveInFlight) {
                this._saveQueued = true;
                return;
            }
            clearTimeout(this._autoTimeout);
            if (!this.hasPending()) {
                this.hasUnsavedChanges = false;
                this.saveState = 'saved';
                return;
            }
            this._saveInFlight = true;
            this.saving = true;
            this.saveState = 'saving';
            this.fieldErrors = {};
            this.saveError = '';
            let failed = false;
            try {
                const keys = this.changedPageKeys();
                if (keys.length) await this.savePageFields(keys);
                const failedDeletes = await this.processDeletions();
                await this.saveBlocks();
                if (failedDeletes > 0) {
                    throw new Error(`${failedDeletes} deleted ${failedDeletes === 1 ? 'block' : 'blocks'} could not be removed. Save again to retry.`);
                }
            } catch (error) {
                failed = true;
                console.error('Save failed:', error);
                this.saveError = error.message || 'Failed to save';
                this._autoBlocked = true; // no retry loop: the next edit (or the Save button) tries again
                this.showNotification(this.saveError, 'error');
            } finally {
                this.saving = false;
                this._saveInFlight = false;
                this.hasUnsavedChanges = this.hasPending();
                this.saveState = failed ? 'error' : (this.hasUnsavedChanges ? 'dirty' : 'saved');
                if (!failed && this._saveQueued) {
                    this._saveQueued = false;
                    this.saveBioPage();
                } else if (!failed) {
                    this.scheduleAutosave();
                }
                this._saveQueued = false;
            }
        },
        // Takes you to the tab that holds the field the server complained about.
        showTabOf(key) {
            const base = String(key || '').split('.')[0];
            const tab = ['title', 'bio', 'badge', 'badge_color', 'avatar_shape', 'avatar_url'].includes(base) ? 'profile'
                : base === 'social_links' || base.startsWith('social') ? 'socials'
                : /color|background|theme|font|shape|shadow|hover|animation|layout|custom_css|header/.test(base) ? 'appearance'
                : 'settings';
            this.activeTab = tab;
            // A refused setting opens the group of cards that holds its field.
            if (tab === 'settings') {
                const field = document.querySelector('[x-model="bioPage.' + String(key || '').split('.')[0] + '"]');
                const section = field?.closest('[data-settings-section]')?.dataset.settingsSection;
                if (section) window.dispatchEvent(new CustomEvent('settings-section', { detail: section }));
            }
        },
        async savePageFields(keys) {
            const raw = Alpine.raw(this.bioPage), sentSnap = this.pageSnapshot(), body = {};
            for (const key of keys) {
                body[key] = key === 'social_links' ? (raw[key] || []).map(({ _uid, ...social }) => social) : raw[key];
            }
            if (body.socials && !Array.isArray(body.socials)) delete body.socials;
            body.base_updated_at = this._baseUpdatedAt;
            const response = await fetch(bioEditorUrl(''), {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' },
                body: JSON.stringify(body)
            });
            if (!response.ok) {
                const errorData = await response.json().catch(() => ({}));
                if (response.status === 422 && errorData.errors) {
                    // Show each problem next to its field (and in the banner), not only in a short toast.
                    this.fieldErrors = Object.fromEntries(Object.entries(errorData.errors).map(([k, v]) => [k, v[0]]));
                    this.showTabOf(Object.keys(this.fieldErrors)[0]);
                    const first = Object.values(this.fieldErrors)[0];
                    const where = Object.keys(this.fieldErrors).map(k => k.replace(/_/g, ' ')).slice(0, 3).join(', ');
                    throw new Error(`${first || 'Some fields are not valid'}${Object.keys(this.fieldErrors).length > 1 ? ` (also: ${where})` : ''}`);
                }
                if (response.status === 409) throw new Error(errorData.message || 'This page was changed in another tab. Reload the editor.');
                if (response.status === 419) throw new Error('Your session expired. Reload the page and sign in again.');
                throw new Error(errorData.message || 'Failed to save');
            }
            const saved = await response.json().catch(() => ({}));
            this.noteRevision(saved.bioPage?.updated_at);
            // What was sent is now what the server has.
            for (const key of keys) this._pageSnap[key] = sentSnap[key];
            if (String(body.password || '').trim()) CONFIG.hasPassword = true;
            if (saved.bioPage?.slug && saved.bioPage.slug !== window.bioEditorSlug) {
                window.bioEditorSlug = saved.bioPage.slug;
                this.previewUrl = bioEditorUrl('/preview');
            }
        },
        // Settings > Page address. It has its own button instead of the autosave: a half typed address must never be saved.
        // Answers what went wrong, or '' when the page has its new address.
        async renamePage(slug, event) {
            const words = CONFIG.rename || {};
            slug = String(slug || '').trim().toLowerCase();
            if (slug === '' || slug === window.bioEditorSlug) return '';
            if (!(await confirmDialog({ ...say('renamePage', { slug }), anchor: event?.currentTarget }))) return '';
            if (this._saveInFlight) return words.wait || 'Please wait for the current save, then try again.';
            this._saveInFlight = true;
            try {
                const response = await fetch(bioEditorUrl(''), {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' },
                    body: JSON.stringify({ slug, base_updated_at: this._baseUpdatedAt }),
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) return data.errors?.slug?.[0] || data.message || words.failed || 'The address could not be changed. Try again.';
                const old = window.bioEditorSlug, saved = data.bioPage?.slug || slug;
                this.noteRevision(data.bioPage?.updated_at);
                window.bioEditorSlug = saved;
                this._pageSnap.slug = JSON.stringify(saved); // the server already has it
                this.bioPage.slug = saved;
                this.previewUrl = bioEditorUrl('/preview');
                this.pages = this.pages.map(pg => (pg.slug === old ? { ...pg, slug: saved } : pg));
                history.replaceState(history.state, '', bioEditorUrl('/edit') + location.search);
                this.showNotification(words.done || 'The page has its new address.', 'success');
                return '';
            } catch (e) {
                return words.failed || 'The address could not be changed. Try again.';
            } finally {
                this._saveInFlight = false;
                this.checkForChanges();
                this.scheduleAutosave();
            }
        },
        async saveBlocks() {
            const pending = new Set(this.dirtyBlockIds);
            const jobs = [];
            let created = false;
            for (const block of this.blocks) {
                if (block.is_new) continue; // still being composed in the block editor
                const key = this.blockKey(Alpine.raw(block));
                if (block.id >= 1000000000) {
                    created = true;
                    jobs.push(this.createBlock(block).then(() => { this._blockSnap[block.id] = key; }));
                } else if (pending.has(block.id) || key !== this._blockSnap[block.id]) {
                    jobs.push(this.updateBlock(block).then(() => { this._blockSnap[block.id] = key; }));
                }
            }
            if (jobs.length) {
                const results = await Promise.allSettled(jobs);
                const rejected = results.find(r => r.status === 'rejected');
                if (rejected) throw new Error(rejected.reason?.message || 'A block could not be saved');
            }
            // Only the ids that were just saved are forgotten: edits made while saving stay pending.
            pending.forEach(id => this.dirtyBlockIds.delete(id));
            // New blocks got real ids: persist the full order once.
            if ((created || this._orderDirty) && !(await this.saveBlocksOrder())) {
                throw new Error(this._orderFailMessage || 'The block order could not be saved');
            }
        },
        markBlockDirty(blockId) {
            if (blockId && blockId < 1000000000) {
                this.dirtyBlockIds.add(blockId);
            }
        },
        async createBlock(block) {
            const response = await fetch(bioEditorUrl('/links'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify(block)
            });
            const data = await response.json().catch(() => ({}));
            if (response.ok) {
                const wasOpen = this.isCollectionOpen(block);
                if (wasOpen) this.setCollectionOpen(block, false);
                // The list keys its elements by _key, so the real id replacing the temporary one does not make Alpine swap the
                // element, which may be under someone's finger (B-1, H-1).
                block._key ??= block.id;
                block.id = data.block?.id || data.id;
                if (wasOpen) this.setCollectionOpen(block, true); // remembered under the id it keeps
                if (data.content_version) block.content_version = data.content_version;
                this.noteRevision(data.page_updated_at);
            } else {
                throw new Error(data.message || 'Failed to create block');
            }
        },
        async updateBlock(block) {
            const response = await fetch(bioEditorUrl(`/links/${block.id}`), {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify(block)
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new Error(data.message || 'Failed to update block');
            }
            // the next save of this block starts from what the server holds now (a product or goal block; the Manage page checks it)
            if (data.content_version) block.content_version = data.content_version;
            this.noteRevision(data.page_updated_at);
        },
        async deleteBlockFromServer(blockId) {
            const response = await fetch(bioEditorUrl(`/links/${blockId}`), {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' }
            });
            // 404: already gone (deleted from another tab), nothing left to retry.
            if (!response.ok && response.status !== 404) {
                throw new Error('Failed to delete block');
            }
            this.noteRevision((await response.json().catch(() => ({}))).page_updated_at);
        },
        async saveBlocksOrder() {
            const requestBody = reorderRequest(this.blocks, this._baseUpdatedAt);
            const linksData = requestBody.links;
            if (linksData.length === 0) return true;
            try {
                const response = await fetch(bioEditorUrl('/links/reorder'), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf(),
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(requestBody)
                });
                if (!response.ok) throw Object.assign(new Error(response.status), { status: response.status });
                this.noteRevision((await response.json().catch(() => ({}))).page_updated_at);
                // A drag made while this request was on its way is not saved yet: keep it pending for the next pass.
                const now = this.blocks.filter(b => b.id < 1000000000).map(b => b.id).join(',');
                this._orderDirty = now !== linksData.map(l => l.id).join(',');
                return true;
            } catch (e) {
                // Autosave of the order must not fail silently (M4): keep the change pending.
                console.error('Reorder failed:', e);
                this._orderDirty = true;
                this.hasUnsavedChanges = true;
                const words = CONFIG.reorder || {};
                let message = words.saveFailed || 'Could not save the new order. Click Save to retry.';
                const why = reorderFailure(e.status);
                if (why === 'expired') {
                    message = words.expired || 'Your session expired. Reload the page and sign in again.';
                } else if (why === 'conflict') {
                    // The page was changed in another tab: saving again cannot help, and the new order stays on screen
                    // (not lost) until the member reloads on purpose. Autosave stops so the message is not repeated.
                    message = words.conflict || 'This page was changed in another tab or window. Reload the editor to get the latest version.';
                    this._autoBlocked = true;
                } else if (why === 'gone') {
                    // a block of this list no longer exists (deleted in another tab): Save could never succeed, the list is stale
                    message = words.gone || 'A block of this page no longer exists. The page is reloading.';
                    this._autoBlocked = true;
                    setTimeout(() => { window.onbeforeunload = null; window.location.reload(); }, 2500);
                }
                this._orderFailMessage = message; // the save that asked for the order says the same, not a generic line
                this.showNotification(message, 'error');
                return false;
            }
        },
        getFontFamily(fontValue) {
            const fontMap = {
                'inter': "'Inter', system-ui, sans-serif",
                'poppins': "'Poppins', system-ui, sans-serif",
                'roboto': "'Roboto', system-ui, sans-serif",
                'montserrat': "'Montserrat', system-ui, sans-serif",
                'nunito': "'Nunito', system-ui, sans-serif",
                'open-sans': "'Open Sans', system-ui, sans-serif",
                'lato': "'Lato', system-ui, sans-serif",
                'raleway': "'Raleway', system-ui, sans-serif",
                'quicksand': "'Quicksand', system-ui, sans-serif",
                'dm-sans': "'DM Sans', system-ui, sans-serif",
                'manrope': "'Manrope', system-ui, sans-serif",
                'plus-jakarta-sans': "'Plus Jakarta Sans', system-ui, sans-serif",
                'lexend': "'Lexend', system-ui, sans-serif",
                'space-grotesk': "'Space Grotesk', system-ui, sans-serif",
                'work-sans': "'Work Sans', system-ui, sans-serif",
                'oswald': "'Oswald', system-ui, sans-serif",
                'playfair-display': "'Playfair Display', Georgia, serif",
                'merriweather': "'Merriweather', Georgia, serif"
            };
            return fontMap[fontValue] || "'Inter', system-ui, sans-serif";
        },
        getFontDisplayName(fontValue) {
            const nameMap = {
                'inter': 'Inter',
                'poppins': 'Poppins',
                'roboto': 'Roboto',
                'montserrat': 'Montserrat',
                'nunito': 'Nunito',
                'open-sans': 'Open Sans',
                'lato': 'Lato',
                'raleway': 'Raleway',
                'quicksand': 'Quicksand',
                'dm-sans': 'DM Sans',
                'manrope': 'Manrope',
                'plus-jakarta-sans': 'Plus Jakarta Sans',
                'lexend': 'Lexend',
                'space-grotesk': 'Space Grotesk',
                'work-sans': 'Work Sans',
                'oswald': 'Oswald',
                'playfair-display': 'Playfair Display',
                'merriweather': 'Merriweather'
            };
            return nameMap[fontValue] || 'Inter';
        },
        getPlatformIcon(brandId) {
            if (!brandId) return '/images/brands/generic-website.svg?v=20251212';
            const brand = this.brands[brandId];
            return brand?.icon ? `/images/brands/${brand.icon}?v=20251212` : `/images/brands/${brandId}.svg?v=20251212`;
        },
        getPlatformColor(brandId) {
            return this.brands[brandId]?.color || '#6366f1';
        },
        // Get current active theme object
        getCurrentTheme() {
            const themeName = this.bioPage.theme || 'default';
            return this.themes[themeName] || this.themes['default'];
        },
        // Get effective button background color (respects theme)
        getEffectiveButtonBg() {
            const theme = this.getCurrentTheme();
            if (this.bioPage.link_bg_color) {
                return this.bioPage.link_bg_color;
            }
            return theme?.link_bg || '#6366f1';
        },
        // Get effective button text color (respects theme)
        getEffectiveButtonText() {
            const theme = this.getCurrentTheme();
            if (this.bioPage.link_text_color) {
                return this.bioPage.link_text_color;
            }
            return theme?.link_text || '#ffffff';
        },
        // Check if block is using auto style (no custom colors set)
        isBlockAutoStyle(block) {
            if (!block) return true;
            return !block.btn_bg_color && !block.btn_text_color && !block.btn_border_color && !block.btn_icon_invert;
        },
        // Toggle auto style for a block
        toggleBlockAutoStyle(block, isAuto) {
            if (isAuto) {
                // Reset all custom styles to follow theme
                block.btn_bg_color = null;
                block.btn_text_color = null;
                block.btn_border_color = null;
                block.btn_icon_invert = false;
            } else {
                // Set initial values based on current theme
                block.btn_bg_color = this.getEffectiveButtonBg();
                block.btn_text_color = this.getEffectiveButtonText();
                block.btn_border_color = null;
                block.btn_icon_invert = false;
            }
            this.markBlockDirty(block.id);
        },
        // Reset block to theme default
        resetBlockToTheme(block) {
            block.btn_bg_color = null;
            block.btn_text_color = null;
            block.btn_border_color = null;
            block.btn_icon_invert = false;
            this.markBlockDirty(block.id);
        },
        // Get auto icon filter based on theme button color
        getAutoIconFilter() {
            const bgColor = this.getEffectiveButtonBg();
            const isLight = this.isLightColor(bgColor);
            return isLight ? 'brightness(0)' : 'brightness(0) invert(1)';
        },
        getSocialPlaceholder(platform) {
            const placeholders = {
                'whatsapp': '+1 234 567 8900',
                'telegram': '@username or phone',
                'twitter': '@username',
                'x': '@username',
                'instagram': '@username',
                'facebook': 'facebook.com/yourpage',
                'youtube': 'youtube.com/@channel',
                'tiktok': '@username',
                'linkedin': 'linkedin.com/in/yourprofile',
                'github': 'github.com/username',
                'email': 'your@email.com',
                'website': 'https://yourwebsite.com',
                'discord': 'discord.gg/invite',
                'spotify': 'open.spotify.com/artist/...',
                'threads': '@username'
            };
            return placeholders[platform] || 'Enter your URL or handle';
        },
        validateSocialInput(index) {
            const social = this.bioPage.social_links[index];
            if (!social || !social.value) return;
            let value = social.value.trim();
            const atPrefixPlatforms = ['instagram', 'twitter', 'x', 'tiktok', 'threads'];
            if (atPrefixPlatforms.includes(social.platform) && !value.startsWith('@') && !value.includes('/')) {
                value = '@' + value;
            }
            this.bioPage.social_links[index].value = value;
        },
        getBlockTypeColor(type) {
            const colors = {
                'link': '#3b82f6',
                'text': '#10b981',
                'image': '#ec4899',
                'divider': '#6b7280',
                'spacer': '#6b7280',
                'header': '#8b5cf6'
            };
            return colors[type] || '#6366f1';
        },
        getBlockDisplayTitle(block) {
            if (!block) return 'Untitled';
            if (block.type === 'text' && block.content) {
                const text = plainText(block.content);
                return text.substring(0, 50) + (text.length > 50 ? '...' : '') || 'Text Block';
            }
            if (block.type === 'image') {
                return block.title || 'Image';
            }
            if (block.type === 'divider') {
                return 'Divider';
            }
            if (block.type === 'header') {
                return block.title || 'Header';
            }
            return block.title || block.content || 'Untitled';
        },
        getBlockTypeIcon(type) {
            const icons = {
                'link': '<svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>',
                'text': '<svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"/></svg>',
                'image': '<svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>',
                'divider': '<svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4"/></svg>',
                'spacer': '<svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>',
                'header': '<svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/></svg>'
            };
            return icons[type] || icons['link'];
        },
        addQuickBlock(type) {
            this.showAddBlockModal = false;
            if (type === 'text') {
                this.textEditorBlock = {
                    id: Date.now(),
                    type: 'text',
                    title: '',
                    url: '',
                    content: '',
                    is_active: true,
                    order: this.blocks.length
                };
                this.showTextEditor = true;
                this.$nextTick(() => {
                    if (this.$refs.richTextEditor) {
                        this.$refs.richTextEditor.innerHTML = '';
                        this.$refs.richTextEditor.focus();
                    }
                });
            } else if (type === 'image') {
                this.showImageUploader = true;
                this.imageUploadTab = 'upload';
                this.imageBlockUrl = '';
                this.imageBlockAlt = '';
                this.imageBlockLink = '';
            } else {
                this.addBlock(type);
            }
        },
        openBlockEditor(block) {
            if (block.type === 'text') {
                this.textEditorBlock = JSON.parse(JSON.stringify(block));
                this.showTextEditor = true;
                this.$nextTick(() => {
                    if (this.$refs.richTextEditor) {
                        this.$refs.richTextEditor.innerHTML = sanitizeHtml(block.content);
                    }
                });
            } else {
                this.linkInputMode = 'create';
                this.editingBlock = JSON.parse(JSON.stringify(block));
            }
        },
        // ---- select mode, archive, restore ----
        toggleSelectMode() { this.selectMode = !this.selectMode; this.selectedIds = []; },
        toggleSelected(id) { this.selectedIds = this.selectedIds.includes(id) ? this.selectedIds.filter(x => x !== id) : [...this.selectedIds, id]; },
        selectAllBlocks() { this.selectedIds = this.selectedIds.length === this.blocks.length ? [] : this.blocks.map(b => b.id); },
        bulkSetActive(on) {
            this.blocks.forEach(b => { if (this.selectedIds.includes(b.id) && b.is_active !== on && !(on && this.heldReason(b))) { b.is_active = on; this.markBlockDirty(b.id); } });
            this.selectedIds = [];
        },
        async bulkDelete(event) {
            const count = this.selectedIds.length;
            if (!count) return;
            if (!(await confirmDialog({ ...say(count === 1 ? 'deleteBlock' : 'deleteBlocks', { count }), danger: true, anchor: event?.currentTarget }))) return;
            [...this.selectedIds].forEach(id => { const i = this.blocks.findIndex(b => b.id === id); if (i >= 0) this.removeBlock(i); });
            this.selectedIds = [];
        },
        async bulkArchive() {
            const ids = [...this.selectedIds];
            for (const id of ids) { const i = this.blocks.findIndex(b => b.id === id); if (i >= 0) await this.archiveBlock(i, true); }
            this.selectedIds = [];
            this.showNotification(ids.length + ' archived', 'success');
        },
        async archiveBlock(index, quiet = false) {
            const block = this.blocks[index];
            if (!block || block.id >= 1000000000) { this.removeBlock(index); return; }
            try {
                const res = await fetch(bioEditorUrl('/links/' + block.id + '/archive'), { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' } });
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Archive failed');
                // by id: the list may have been reordered while the request was on its way
                removeById(this.blocks, block.id);
                this.blocks.forEach((b, i) => b.order = i);
                this.archived.unshift(data.link);
                if (!quiet) this.showNotification('Archived. Restore it any time from the archived list.', 'success');
                this.refreshPreview && this.refreshPreview();
            } catch (e) { this.showNotification(e.message || 'Failed to archive', 'error'); }
        },
        async restoreBlock(item) {
            // a second click while the first is on its way would put the same block in the list twice
            this._restoring ||= new Set();
            if (this._restoring.has(item.id)) return;
            this._restoring.add(item.id);
            try {
                const res = await fetch(bioEditorUrl('/links/' + item.id + '/restore'), { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' } });
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Restore failed');
                this.archived = this.archived.filter(a => a.id !== item.id);
                addOnce(this.blocks, data.link);
                this.showNotification('Restored', 'success');
                this.refreshPreview && this.refreshPreview();
            } catch (e) { this.showNotification(e.message || 'Failed to restore', 'error'); }
            finally { this._restoring.delete(item.id); }
        },
        async deleteArchived(item, event) {
            if (!(await confirmDialog({ ...say('deleteArchived'), danger: true, subject: this.getBlockDisplayTitle(item), anchor: event?.currentTarget }))) return;
            await this.deleteBlockFromServer(item.id);
            this.archived = this.archived.filter(a => a.id !== item.id);
        },
        // The delete button of a block row: asks first, naming the block. A block that was never saved has
        // nothing to lose and goes at once. removeBlock itself stays silent for bulk delete and archive.
        async askRemoveBlock(index, event) {
            const block = this.blocks[index];
            if (!block) return;
            if (block.id && block.id < 1000000000) {
                const anchor = event?.currentTarget;
                if (!(await confirmDialog({ ...say('deleteBlock'), danger: true, subject: this.getBlockDisplayTitle(block), anchor }))) return;
            }
            const at = this.blocks.findIndex(b => b.id === block.id);
            if (at >= 0) this.removeBlock(at);
        },
        removeBlock(index) {
            const block = this.blocks[index];
            this.blocks.splice(index, 1);
            this.blocks.forEach((b, i) => b.order = i);
            if (block.id && block.id < 1000000000) {
                this.deletedBlockIds.push(block.id);
                this.checkForChanges();
            }
        },
        openTextEditor(block) {
            this.textEditorBlock = JSON.parse(JSON.stringify(block));
            this.showTextEditor = true;
            this.$nextTick(() => {
                if (this.$refs.richTextEditor) {
                    this.$refs.richTextEditor.innerHTML = sanitizeHtml(this.textEditorBlock?.content);
                }
            });
        },
        formatText(command) {
            document.execCommand(command, false, null);
            if (this.$refs.richTextEditor) {
                this.$refs.richTextEditor.focus();
            }
        },
        updateTextBlockContent(event) {
            if (this.textEditorBlock) {
                this.textEditorBlock.content = event.target.innerHTML;
            }
        },
        saveTextBlock() {
            if (this.textEditorBlock) {
                const index = this.blocks.findIndex(b => b.id === this.textEditorBlock.id);
                if (index !== -1) {
                    // a plain copy: spreading the editor's proxy leaves proxies in its nested fields (settings, faq_items)
                    this.blocks[index] = JSON.parse(JSON.stringify(this.textEditorBlock));
                } else {
                    this.blocks.push(JSON.parse(JSON.stringify(this.textEditorBlock)));
                }
                if (this.editingBlock && this.editingBlock.id === this.textEditorBlock.id) {
                    this.editingBlock.content = this.textEditorBlock.content;
                }
                this.markBlockDirty(this.textEditorBlock.id);
            }
            this.showTextEditor = false;
            this.textEditorBlock = null;
        },
        async uploadBlockImage(event, block) {
            const file = event.target.files[0];
            if (!file) return;
            if (!file.type.startsWith('image/') || isSvg(file)) {
                this.showNotification(isSvg(file) ? RASTER_ONLY() : 'Please select an image file', 'error');
                return;
            }
            if (tooBig(file, 'image')) {
                this.showNotification(tooBig(file, 'image'), 'error');
                event.target.value = '';
                return;
            }
            const formData = new FormData();
            formData.append('image', file);
            formData.append('_token', csrf());
            this.saving = true;
            try {
                const response = await fetch(bioEditorUrl('/upload-image'), {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    body: formData
                });
                const data = await response.json().catch(() => ({}));
                if (data.image_url) {
                    block.content = block.thumbnail_url = data.image_url.startsWith('http') || data.image_url.startsWith('/') ? data.image_url : '/storage/' + data.image_url;
                    this.markBlockDirty(block.id);
                    this.showNotification('Image uploaded!', 'success');
                } else {
                    throw new Error(uploadError(data, 'image', response.status));
                }
            } catch(e) {
                console.error('Upload error:', e);
                this.showNotification(((CONFIG.uploads || {}).imageFailed || 'Failed to upload image: :reason').replace(':reason', e.message || ''), 'error');
            } finally {
                this.saving = false;
            }
        },
        async uploadImageBlock(event) {
            const file = event.target.files[0];
            if (!file) return;
            if (isSvg(file) || tooBig(file, 'image')) { this.showNotification(isSvg(file) ? RASTER_ONLY() : tooBig(file, 'image'), 'error'); event.target.value = ''; return; }
            this.saving = true;
            const formData = new FormData();
            formData.append('image', file);
            formData.append('_token', csrf());
            try {
                const response = await fetch(bioEditorUrl('/upload-image'), {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    body: formData
                });
                const data = await response.json().catch(() => ({}));
                if (data.image_url) {
                    const imageUrl = data.image_url.startsWith('/') ? data.image_url : '/storage/' + data.image_url;
                    const newBlock = {
                        id: Date.now(),
                        type: 'image',
                        title: '', // the title shows as a caption under the picture: never the file name
                        url: '',
                        content: imageUrl,
                        thumbnail_url: imageUrl,
                        is_active: true,
                        order: this.blocks.length
                    };
                    this.blocks.push(newBlock);
                    this.showImageUploader = false;
                    this.imageBlockUrl = '';
                    this.imageBlockAlt = '';
                    this.showNotification('Image uploaded!', 'success');
                } else {
                    throw new Error(uploadError(data, 'image', response.status));
                }
            } catch (error) {
                console.error('Image upload error:', error);
                this.showNotification(((CONFIG.uploads || {}).imageFailed || 'Failed to upload image: :reason').replace(':reason', error.message || ''), 'error');
            } finally {
                this.saving = false;
            }
        },
        // ---- "Choose from PixelHop": pictures the member already uploaded there; the page keeps the address ----
        pixelhopAvailable() {
            return !!CONFIG.pixelhop && !this.pixelhop.unavailable;
        },
        pixelhopStrings() {
            return (CONFIG.pixelhop && CONFIG.pixelhop.strings) || {};
        },
        // A file dropped on the quick-add uploader: the same handler as the file chooser, with the dropped files.
        dropImageBlock(event) {
            const files = event.dataTransfer && event.dataTransfer.files;
            if (!files || !files.length) return;
            this.uploadImageBlock({ target: { files, value: '' } });
        },
        openPixelHop(target) {
            if (!this.pixelhopAvailable()) return;
            Object.assign(this.pixelhop, { open: true, target, type: 'image', items: [], next: '', total: 0, loaded: false, error: '', hotlinksBlocked: false, picked: [] });
            this.loadPixelHop();
        },
        closePixelHop() {
            this.pixelhop.open = false;
            this.pixelhop.target = null;
        },
        async loadPixelHop(more = false) {
            if (this.pixelhop.loading) return;
            this.pixelhop.loading = true;
            this.pixelhop.error = '';
            const params = new URLSearchParams({ type: this.pixelhop.type, limit: '40' });
            if (more && this.pixelhop.next) params.set('cursor', this.pixelhop.next);
            try {
                const res = await fetch(CONFIG.pixelhop.url + '?' + params.toString(), { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    // 404 no_account: the member has no PixelHop account yet (message from the server). Anything
                    // else: PixelHop is not reachable; the buttons go away for this editing session, uploads stay.
                    this.pixelhop.error = data.message || this.pixelhopStrings().failed;
                    if (res.status !== 404) this.pixelhop.unavailable = true;
                    return;
                }
                this.pixelhop.items = more ? this.pixelhop.items.concat(data.items || []) : (data.items || []);
                this.pixelhop.next = data.next || '';
                this.pixelhop.total = data.total || this.pixelhop.items.length;
                this.pixelhop.hotlinksBlocked = !!data.hotlinks_blocked;
                this.pixelhop.loaded = true;
            } catch (e) {
                this.pixelhop.error = this.pixelhopStrings().failed;
                this.pixelhop.unavailable = true;
            } finally {
                this.pixelhop.loading = false;
            }
        },
        // Only an address on one of the allowed PixelHop origins is ever written into the page (the server checks again):
        // https on a listed host, or plain http where the list says "http://host[:port]" (a developer's own PixelHop).
        pixelhopUrlOk(url) {
            try {
                const u = new URL(url);
                const hosts = CONFIG.pixelhop.hosts || [];
                const origin = u.protocol === 'https:' ? (u.port ? null : u.hostname.toLowerCase()) : (u.protocol === 'http:' ? 'http://' + u.host.toLowerCase() : null);
                return origin !== null && hosts.includes(origin) && /^\/i\/[A-Za-z0-9][A-Za-z0-9._-]*\.[a-z0-9]{1,5}$/.test(u.pathname);
            } catch (e) {
                return false;
            }
        },
        pickPixelHop(item) {
            if (!item || !this.pixelhopUrlOk(item.url)) return;
            const url = item.url;
            const alt = item.alt || item.title || '';
            switch (this.pixelhop.target) {
                case 'avatar':
                    this.bioPage.avatar_url = url;
                    break;
                case 'cover':
                    this.bioPage.cover_image = url;
                    break;
                case 'favicon':
                    this.bioPage.favicon = url;
                    break;
                case 'background':
                    // an https address also serves the preview; a developer's plain-http PixelHop only the page (background_image)
                    this.bioPage.background_image = url;
                    this.bioPage.background_value = /^https:/i.test(url) ? url : '';
                    this.bioPage.background_type = 'image';
                    break;
                case 'og':
                    this.bioPage.og_image = url;
                    break;
                case 'product':
                    if (!this.editingBlock) return;
                    this.editingBlock.content = this.editingBlock.thumbnail_url = url;
                    this.markBlockDirty(this.editingBlock.id);
                    break;
                case 'icon': {
                    const block = this.iconPickerBlock || this.editingBlock;
                    if (!block) return;
                    block.custom_icon = url;
                    block.brand = null;
                    if (this.iconPickerBlock) {
                        const index = this.blocks.findIndex(b => b.id === this.iconPickerBlock.id);
                        if (index !== -1) {
                            this.blocks[index].custom_icon = url;
                            this.blocks[index].brand = null;
                            this.markBlockDirty(this.blocks[index].id);
                        }
                    }
                    this.showIconPicker = false;
                    this.iconPickerBlock = null;
                    break;
                }
                case 'image-block':
                    if (!this.editingBlock) return;
                    this.editingBlock.content = this.editingBlock.thumbnail_url = url;
                    if (!this.editingBlock.title && alt) this.editingBlock.title = alt;
                    this.markBlockDirty(this.editingBlock.id);
                    break;
                case 'image-new':
                    this.blocks.push({ id: Date.now(), type: 'image', title: alt, url: '', content: url, thumbnail_url: url, is_active: true, order: this.blocks.length });
                    this.showImageUploader = false;
                    this.imageBlockUrl = '';
                    this.imageBlockAlt = '';
                    break;
                case 'carousel': {
                    if (!this.editingBlock) return;
                    const images = this.editingBlock.settings?.images || [];
                    if (images.length >= 10) { this.pixelhop.error = this.pixelhopStrings().full; return; }
                    if (images.some(img => img.url === url)) return;
                    this.setProductSetting('images', [...images, { url, caption: alt.slice(0, 100) }]);
                    this.pixelhop.picked.push(item.id);
                    this.showNotification(this.pixelhopStrings().picked, 'success');
                    if (images.length + 1 >= 10) this.closePixelHop();
                    return; // the carousel takes several pictures: the dialog stays open
                }
                default:
                    return;
            }
            this.pixelhop.picked.push(item.id);
            this.showNotification(this.pixelhopStrings().picked, 'success');
            this.closePixelHop();
        },
        saveImageBlock() {
            if (this.imageBlockUrl) {
                const newBlock = {
                    id: Date.now(),
                    type: 'image',
                    title: this.imageBlockAlt || '',
                    url: '',
                    content: this.imageBlockUrl,
                    thumbnail_url: this.imageBlockUrl,
                    is_active: true,
                    order: this.blocks.length
                };
                this.blocks.push(newBlock);
                this.showImageUploader = false;
                this.imageBlockUrl = '';
                this.imageBlockAlt = '';
                this.showNotification('Image added!', 'success');
            } else {
                this.showNotification('Please enter an image URL', 'error');
            }
        },
        openIconPicker(block = null) {
            this.iconPickerBlock = block;
            this.showIconPicker = true;
            this.iconSearch = '';
        },
        openIconPickerSafe(block) {
            if (!block) {
                console.error('No block provided to icon picker');
                return;
            }
            this.iconPickerBlock = block;
            this.showIconPicker = true;
            this.iconSearch = '';
        },
        setBlockIcon(brandId) {
            const targetBlock = this.iconPickerBlock || this.editingBlock;
            if (targetBlock) {
                targetBlock.brand = brandId;
                if (!targetBlock.title) {
                    targetBlock.title = this.brands[brandId]?.name || brandId;
                }
                if (this.iconPickerBlock) {
                    const index = this.blocks.findIndex(b => b.id === this.iconPickerBlock.id);
                    if (index !== -1) {
                        this.blocks[index].brand = brandId;
                        if (!this.blocks[index].title) {
                            this.blocks[index].title = this.brands[brandId]?.name || brandId;
                        }
                    }
                }
            }
            this.showIconPicker = false;
            this.iconPickerBlock = null;
        },
        async uploadCustomIcon(event) {
            const file = event.target.files[0];
            if (!file) return;
            if (tooBig(file, 'icon')) {
                this.showNotification(tooBig(file, 'icon'), 'error');
                event.target.value = '';
                return;
            }
            const formData = new FormData();
            formData.append('icon', file);
            try {
                const response = await fetch(bioEditorUrl('/upload-icon'), {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' },
                    body: formData
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok || !data.success || !data.icon_url) {
                    // 422 carries the reason (for example an SVG with scripts); show it instead of a generic failure
                    throw new Error(uploadError(data, 'icon', response.status));
                }
                const targetBlock = this.iconPickerBlock || this.editingBlock;
                if (targetBlock) {
                    targetBlock.custom_icon = data.icon_url;
                    targetBlock.brand = null;
                    if (this.iconPickerBlock) {
                        const index = this.blocks.findIndex(b => b.id === this.iconPickerBlock.id);
                        if (index !== -1) {
                            this.blocks[index].custom_icon = data.icon_url;
                            this.blocks[index].brand = null;
                            this.markBlockDirty(this.blocks[index].id);
                        }
                    }
                }
                this.showNotification('Icon uploaded!', 'success');
                this.showIconPicker = false;
                this.iconPickerBlock = null;
            } catch (error) {
                this.showNotification(error.message || 'Failed to upload icon', 'error');
                console.error(error);
            }
            event.target.value = '';
        },
        // Expands handles/phone numbers into full URLs. Runs on blur and before
        // saving - never while typing, so the field doesn't change under the cursor.
        processUrl(block, immediate = false) {
            if (this.urlInputTimeout) clearTimeout(this.urlInputTimeout);
            const run = () => {
                if (!block) return;
                let url = (block.url || '').trim();
                if (!url) return;
                // EARLY CHECK: Detect email pattern first - before any other processing
                // Matches: user@domain.com, test.user+tag@example.co.uk, etc.
                const emailPattern = /^[\w.+\-]+@[\w.\-]+\.[a-z]{2,}$/i;
                const isEmail = emailPattern.test(url.replace(/^mailto:/i, ''));
                // If it looks like an email (with or without mailto:), handle it specially
                if (isEmail || url.toLowerCase().startsWith('mailto:')) {
                    const cleanEmail = url.replace(/^mailto:/i, '').trim();
                    if (emailPattern.test(cleanEmail)) {
                        block.url = 'mailto:' + cleanEmail;
                    }
                    return; // Don't process further - this is an email
                }
                // Handle tel: prefix for phone numbers
                if (url.toLowerCase().startsWith('tel:')) {
                    return; // Already has tel: prefix, don't modify
                }
                // Handle sms: prefix for SMS
                if (url.toLowerCase().startsWith('sms:')) {
                    return; // Already has sms: prefix, don't modify
                }
                // Handle http:// (without s) - keep as is
                if (url.toLowerCase().startsWith('http://')) {
                    return; // Keep http:// as is, don't force https
                }
                const brandId = block.brand;
                const brand = this.brands[brandId];
                const usernamePatterns = {
                    'instagram': 'https://instagram.com/',
                    'x': 'https://x.com/',
                    'threads': 'https://threads.net/@',
                    'tiktok': 'https://tiktok.com/@',
                    'snapchat': 'https://snapchat.com/add/',
                    'telegram': 'https://t.me/',
                    'line': 'https://line.me/ti/p/',
                    'bluesky': 'https://bsky.app/profile/',
                };
                const subdomainPatterns = {
                    'tumblr': '.tumblr.com',
                    'bandcamp': '.bandcamp.com',
                };
                const pathPatterns = {
                    'facebook': 'https://facebook.com/',
                    'youtube': 'https://youtube.com/@',
                    'linkedin': 'https://linkedin.com/in/',
                    'pinterest': 'https://pinterest.com/',
                    'reddit': 'https://reddit.com/u/',
                    'twitch': 'https://twitch.tv/',
                    'github': 'https://github.com/',
                    'gitlab': 'https://gitlab.com/',
                    'spotify': 'https://open.spotify.com/',
                    'soundcloud': 'https://soundcloud.com/',
                    'discord': 'https://discord.gg/',
                    'messenger': 'https://m.me/',
                };
                if (url.match(/^https?:\/\//i)) {
                    return;
                }
                if (url.match(/^[a-z]+:/i)) {
                    return;
                }
                if (url.startsWith('@')) {
                    const username = url.substring(1);
                    if (brandId && usernamePatterns[brandId]) {
                        block.url = usernamePatterns[brandId] + username;
                        return;
                    }
                    return;
                }
                if (brandId === 'whatsapp') {
                    if (url.match(/^\+[\d\s\-()]+$/)) {
                        const phone = url.replace(/[\s\-()]/g, '').replace(/^\+/, '');
                        block.url = 'https://wa.me/' + phone;
                        return;
                    }
                    if (url.match(/^https?:\/\/(wa\.me|api\.whatsapp\.com)/i)) {
                        return;
                    }
                    return;
                }
                if (brandId === 'signal') {
                    if (url.match(/^\+[\d\s\-()]+$/)) {
                        const phone = url.replace(/[\s\-()]/g, '').replace(/^\+/, '');
                        block.url = 'https://signal.me/#p/+' + phone;
                        return;
                    }
                    return;
                }
                if (brandId && subdomainPatterns[brandId]) {
                    if (!url.includes('.')) {
                        block.url = 'https://' + url + subdomainPatterns[brandId];
                        return;
                    }
                }
                if (brandId && pathPatterns[brandId]) {
                    if (!url.includes('.') && !url.includes('/')) {
                        block.url = pathPatterns[brandId] + url;
                        return;
                    }
                }
                if (brandId === 'reddit') {
                    if (url.startsWith('u/') || url.startsWith('r/')) {
                        block.url = 'https://reddit.com/' + url;
                        return;
                    }
                }
                if (brandId === 'discord') {
                    if (!url.includes('.') && !url.includes('/')) {
                        block.url = 'https://discord.gg/' + url;
                        return;
                    }
                }
                // Phone and SMS - handle phone numbers with proper prefixes
                if (brandId === 'phone') {
                    if (url.match(/^\+?[\d\s\-()]+$/)) {
                        const phone = url.replace(/[\s\-()]/g, '');
                        block.url = 'tel:' + phone;
                        return;
                    }
                    return;
                }
                if (brandId === 'sms') {
                    if (url.match(/^\+?[\d\s\-()]+$/)) {
                        const phone = url.replace(/[\s\-()]/g, '');
                        block.url = 'sms:' + phone;
                        return;
                    }
                    return;
                }
                if (brandId === 'email') {
                    // Already handled above in early check
                    return;
                }
                if (url.includes('.')) {
                    block.url = 'https://' + url;
                }
            };
            if (immediate) {
                run();
            } else {
                this.urlInputTimeout = setTimeout(run, 1000);
            }
        },
        validateBrandUrl(block) {
            if (!block.brand || !block.url) return true;
            const brandDomains = {
                // Social Media
                'facebook': ['facebook.com', 'fb.com', 'fb.me'],
                'instagram': ['instagram.com', 'instagr.am'],
                'x': ['x.com', 'twitter.com'],
                'threads': ['threads.net'],
                'tiktok': ['tiktok.com', 'vm.tiktok.com'],
                'youtube': ['youtube.com', 'youtu.be', 'm.youtube.com'],
                'youtube-music': ['music.youtube.com'],
                'linkedin': ['linkedin.com'],
                'pinterest': ['pinterest.com', 'pin.it'],
                'snapchat': ['snapchat.com'],
                'reddit': ['reddit.com'],
                'tumblr': ['tumblr.com'],
                'bluesky': ['bsky.app'],
                'mastodon': [], // Allows any Mastodon instance
                // Messaging
                'whatsapp': ['wa.me', 'api.whatsapp.com'],
                'telegram': ['t.me', 'telegram.me'],
                'messenger': ['m.me', 'messenger.com'],
                'discord': ['discord.gg', 'discord.com'],
                'signal': ['signal.me'],
                'line': ['line.me'],
                'slack': ['slack.com'],
                // Music & Audio
                'spotify': ['open.spotify.com', 'spotify.com'],
                'apple-music': ['music.apple.com'],
                'apple-podcasts': ['podcasts.apple.com'],
                'amazon-music': ['music.amazon.com', 'amazon.com/music'],
                'soundcloud': ['soundcloud.com'],
                'bandcamp': ['bandcamp.com'],
                'deezer': ['deezer.com'],
                'tidal': ['tidal.com', 'listen.tidal.com'],
                'audiomack': ['audiomack.com'],
                // Video & Streaming
                'twitch': ['twitch.tv'],
                'vimeo': ['vimeo.com'],
                'dailymotion': ['dailymotion.com'],
                'kick': ['kick.com'],
                'rumble': ['rumble.com'],
                // Development
                'github': ['github.com'],
                'gitlab': ['gitlab.com'],
                'bitbucket': ['bitbucket.org'],
                'codepen': ['codepen.io'],
                'codesandbox': ['codesandbox.io'],
                'replit': ['replit.com'],
                'stackoverflow': ['stackoverflow.com'],
                'dev': ['dev.to'],
                'hashnode': ['hashnode.dev', 'hashnode.com'],
                // Design & Creative
                'dribbble': ['dribbble.com'],
                'behance': ['behance.net'],
                'figma': ['figma.com'],
                'artstation': ['artstation.com'],
                'deviantart': ['deviantart.com'],
                // Business & Productivity
                'notion': ['notion.so', 'notion.site'],
                'trello': ['trello.com'],
                'medium': ['medium.com'],
                'substack': ['substack.com'],
                'producthunt': ['producthunt.com'],
                'xing': ['xing.com'],
                // Gaming
                'steam': ['steamcommunity.com', 'store.steampowered.com'],
                'playstation': ['playstation.com', 'psnprofiles.com'],
                'xbox': ['xbox.com', 'xboxgamertag.com'],
                'nintendo': ['nintendo.com'],
                'epic-games': ['epicgames.com', 'store.epicgames.com'],
                'gog': ['gog.com'],
                'itch-io': ['itch.io'],
                'osu': ['osu.ppy.sh'],
                'vrchat': ['vrchat.com'],
                'roblox': ['roblox.com'],
                'battlenet': ['battle.net', 'blizzard.com'],
                // Payments & Finance
                'paypal': ['paypal.com', 'paypal.me'],
                'venmo': ['venmo.com'],
                'cashapp': ['cash.app'],
                'ko-fi': ['ko-fi.com'],
                'patreon': ['patreon.com'],
                'buymeacoffee': ['buymeacoffee.com'],
                // Shopping & E-commerce
                'amazon': ['amazon.com', 'amazon.co.uk', 'amazon.de', 'amazon.fr', 'amazon.ca', 'amazon.es', 'amazon.it'],
                'ebay': ['ebay.com', 'ebay.co.uk', 'ebay.de'],
                'etsy': ['etsy.com'],
                'shopify': ['myshopify.com'],
                // App Stores
                'appstore': ['apps.apple.com'],
                'playstore': ['play.google.com'],
                // Web3 & NFT
                'opensea': ['opensea.io'],
                'rarible': ['rarible.com'],
                'foundation': ['foundation.app'],
                // Extended platforms
                'clubhouse': ['clubhouse.com'],
                'guilded': ['guilded.gg'],
                'cameo': ['cameo.com'],
                'ngl': ['ngl.link'],
                'researchgate': ['researchgate.net'],
                'orcid': ['orcid.org'],
            };
            const domains = brandDomains[block.brand];
            if (!domains || domains.length === 0) return true;
            try {
                const urlObj = new URL(block.url);
                const hostname = urlObj.hostname.replace('www.', '');
                return domains.some(d => hostname === d || hostname.endsWith('.' + d));
            } catch (e) {
                return false;
            }
        },
        validatePlatformUrl(block) {
            if (!block) return true;
            if (!block.brand || !block.url) {
                block._urlError = null;
                return true;
            }
            const url = (block.url || '').trim();
            if (!url) {
                block._urlError = null;
                return true;
            }
            const brandId = block.brand;
            const brand = this.brands[brandId];
            const validationRules = {
                'signal': {
                    pattern: /^(\+\d{10,15}|https?:\/\/signal\.me\/#p\/\+\d+)$/,
                    message: 'Phone number with country code required (e.g., +1234567890)',
                    example: '+1234567890'
                },
                'whatsapp': {
                    pattern: /^(\+\d{10,15}|https?:\/\/(wa\.me|api\.whatsapp\.com)\/\d+.*)$/,
                    message: 'Phone with country code required (e.g., +1234567890) or wa.me link',
                    example: '+1234567890'
                },
                'instagram': {
                    pattern: /^(@?[\w.]+|https?:\/\/(www\.)?instagram\.com\/[\w.]+\/?.*$)/i,
                    message: 'Enter Instagram username or URL (e.g., @username or instagram.com/username)',
                    example: '@username'
                },
                'x': {
                    pattern: /^(@?[\w]+|https?:\/\/(www\.)?(x|twitter)\.com\/[\w]+\/?.*$)/i,
                    message: 'Enter X/Twitter username or URL (e.g., @username or x.com/username)',
                    example: '@username'
                },
                'twitter': {
                    pattern: /^(@?[\w]+|https?:\/\/(www\.)?(x|twitter)\.com\/[\w]+\/?.*$)/i,
                    message: 'Enter X/Twitter username or URL',
                    example: '@username'
                },
                'tiktok': {
                    pattern: /^(@?[\w.]+|https?:\/\/(www\.)?tiktok\.com\/@?[\w.]+\/?.*$)/i,
                    message: 'Enter TikTok username or URL (e.g., @username or tiktok.com/@username)',
                    example: '@username'
                },
                'telegram': {
                    pattern: /^(@?[\w]+|https?:\/\/(t\.me|telegram\.me)\/[\w]+\/?.*$)/i,
                    message: 'Enter Telegram username or URL (e.g., @username or t.me/username)',
                    example: 't.me/username'
                },
                'line': {
                    pattern: /^(@[\w\-]+|https?:\/\/line\.me\/.+)$/i,
                    message: 'Enter LINE ID (e.g., @lineid)',
                    example: '@lineid'
                },
                'messenger': {
                    pattern: /^([\w.]+|https?:\/\/(m\.me|messenger\.com)\/.+)$/i,
                    message: 'Enter Messenger username or m.me link',
                    example: 'm.me/username'
                },
                'discord': {
                    pattern: /^([\w]+|https?:\/\/(discord\.gg|discord\.com\/(invite)?)\/.+)$/i,
                    message: 'Enter Discord invite code or discord.gg link',
                    example: 'discord.gg/invitecode'
                },
                'threads': {
                    pattern: /^(@?[\w.]+|https?:\/\/(www\.)?threads\.net\/@?[\w.]+\/?.*$)/i,
                    message: 'Enter Threads username or URL (e.g., @username)',
                    example: '@username'
                },
                'youtube': {
                    pattern: /^https?:\/\/(www\.)?(youtube\.com|youtu\.be|m\.youtube\.com)\/.+$/i,
                    message: 'YouTube URL: youtube.com/@channel, youtu.be/VIDEO, or m.youtube.com/...',
                    example: 'youtube.com/@channel or youtu.be/videoID'
                },
                'spotify': {
                    pattern: /^https?:\/\/(open\.)?spotify\.com\/.+$/i,
                    message: 'Enter a valid Spotify URL (open.spotify.com/...)',
                    example: 'open.spotify.com/track/...'
                },
                'soundcloud': {
                    pattern: /^https?:\/\/(www\.)?soundcloud\.com\/.+$/i,
                    message: 'Enter a valid SoundCloud URL (soundcloud.com/...)',
                    example: 'soundcloud.com/username'
                },
                'github': {
                    pattern: /^https?:\/\/(www\.)?github\.com\/[\w\-]+\/?.*$/i,
                    message: 'Enter a valid GitHub URL (github.com/username)',
                    example: 'github.com/username'
                },
                'linkedin': {
                    pattern: /^https?:\/\/(www\.)?linkedin\.com\/(in|company)\/[\w\-]+\/?.*$/i,
                    message: 'Enter a valid LinkedIn URL (linkedin.com/in/profile)',
                    example: 'linkedin.com/in/profile'
                },
                'facebook': {
                    pattern: /^https?:\/\/(www\.)?(facebook|fb)\.(com|me)\/.+$/i,
                    message: 'Enter a valid Facebook URL (facebook.com/...)',
                    example: 'facebook.com/username'
                },
                'twitch': {
                    pattern: /^https?:\/\/(www\.)?twitch\.tv\/[\w_]+\/?.*$/i,
                    message: 'Enter a valid Twitch URL (twitch.tv/username)',
                    example: 'twitch.tv/username'
                },
                'pinterest': {
                    pattern: /^https?:\/\/(www\.)?pinterest\.com\/.+$/i,
                    message: 'Enter a valid Pinterest URL (pinterest.com/...)',
                    example: 'pinterest.com/username'
                },
                'reddit': {
                    pattern: /^https?:\/\/(www\.)?reddit\.com\/(u|r|user)\/.+$/i,
                    message: 'Enter a valid Reddit URL (reddit.com/u/... or reddit.com/r/...)',
                    example: 'reddit.com/u/username'
                },
                'patreon': {
                    pattern: /^https?:\/\/(www\.)?patreon\.com\/[\w\-]+\/?.*$/i,
                    message: 'Enter a valid Patreon URL (patreon.com/username)',
                    example: 'patreon.com/username'
                },
                'ko-fi': {
                    pattern: /^https?:\/\/(www\.)?ko-fi\.com\/[\w]+\/?.*$/i,
                    message: 'Enter a valid Ko-fi URL (ko-fi.com/username)',
                    example: 'ko-fi.com/username'
                },
                'buy-me-a-coffee': {
                    pattern: /^https?:\/\/(www\.)?buymeacoffee\.com\/[\w]+\/?.*$/i,
                    message: 'Enter a valid Buy Me a Coffee URL (buymeacoffee.com/username)',
                    example: 'buymeacoffee.com/username'
                },
                'paypal': {
                    pattern: /^https?:\/\/(www\.)?paypal\.(me|com)\/[\w]+\/?.*$/i,
                    message: 'Enter a valid PayPal URL (paypal.me/username)',
                    example: 'paypal.me/username'
                },
                'venmo': {
                    pattern: /^(@?[\w]+|https?:\/\/(www\.)?venmo\.com\/[\w]+.*)$/i,
                    message: 'Enter Venmo username (e.g., @username)',
                    example: '@username'
                },
                'cash-app': {
                    pattern: /^(\$[\w]+|https?:\/\/(www\.)?cash\.app\/\$[\w]+.*)$/i,
                    message: 'Enter Cash App cashtag (e.g., $cashtag)',
                    example: '$cashtag'
                },
                'snapchat': {
                    pattern: /^(@?[\w]+|https?:\/\/(www\.)?snapchat\.com\/add\/[\w]+.*)$/i,
                    message: 'Enter Snapchat username (e.g., @username)',
                    example: '@username'
                },
                'bluesky': {
                    pattern: /^(@?[\w.-]+\.bsky\.social|@?[\w.-]+|https?:\/\/bsky\.app\/profile\/.+)$/i,
                    message: 'Enter Bluesky handle (e.g., @handle.bsky.social)',
                    example: '@handle.bsky.social'
                },
                'mastodon': {
                    pattern: /^(@?[\w]+@[\w.-]+|https?:\/\/.+\/@?[\w]+.*)$/i,
                    message: 'Enter Mastodon handle (e.g., @user@instance.social)',
                    example: '@user@instance.social'
                },
                'behance': {
                    pattern: /^https?:\/\/(www\.)?behance\.net\/[\w]+\/?.*$/i,
                    message: 'Enter a valid Behance URL (behance.net/username)',
                    example: 'behance.net/username'
                },
                'dribbble': {
                    pattern: /^https?:\/\/(www\.)?dribbble\.com\/[\w]+\/?.*$/i,
                    message: 'Enter a valid Dribbble URL (dribbble.com/username)',
                    example: 'dribbble.com/username'
                },
                'medium': {
                    pattern: /^https?:\/\/(www\.)?medium\.com\/@?[\w]+\/?.*$/i,
                    message: 'Enter a valid Medium URL (medium.com/@username)',
                    example: 'medium.com/@username'
                },
                'figma': {
                    pattern: /^https?:\/\/(www\.)?figma\.com\/@?[\w]+\/?.*$/i,
                    message: 'Enter a valid Figma URL (figma.com/@username)',
                    example: 'figma.com/@username'
                },
                'notion': {
                    pattern: /^https?:\/\/(www\.)?(notion\.so|notion\.site)\/.+$/i,
                    message: 'Enter a valid Notion URL (notion.so/...)',
                    example: 'notion.so/...'
                },
                'calendly': {
                    pattern: /^https?:\/\/(www\.)?calendly\.com\/[\w\-]+\/?.*$/i,
                    message: 'Enter a valid Calendly URL (calendly.com/username)',
                    example: 'calendly.com/username'
                },
                'vimeo': {
                    pattern: /^https?:\/\/(www\.)?vimeo\.com\/.+$/i,
                    message: 'Enter a valid Vimeo URL (vimeo.com/...)',
                    example: 'vimeo.com/username'
                },
                'apple-music': {
                    pattern: /^https?:\/\/music\.apple\.com\/.+$/i,
                    message: 'Enter a valid Apple Music URL (music.apple.com/...)',
                    example: 'music.apple.com/...'
                },
                'apple-podcasts': {
                    pattern: /^https?:\/\/podcasts\.apple\.com\/.+$/i,
                    message: 'Enter a valid Apple Podcasts URL (podcasts.apple.com/...)',
                    example: 'podcasts.apple.com/...'
                },
                'youtube-music': {
                    pattern: /^https?:\/\/music\.youtube\.com\/.+$/i,
                    message: 'Enter a valid YouTube Music URL (music.youtube.com/...)',
                    example: 'music.youtube.com/...'
                },
                'amazon-music': {
                    pattern: /^https?:\/\/music\.amazon\.(com|co\.\w+)\/.+$/i,
                    message: 'Enter a valid Amazon Music URL (music.amazon.com/...)',
                    example: 'music.amazon.com/...'
                },
                'bandcamp': {
                    pattern: /^https?:\/\/[\w\-]+\.bandcamp\.com\/?.*$/i,
                    message: 'Enter a valid Bandcamp URL (username.bandcamp.com)',
                    example: 'username.bandcamp.com'
                },
                'tumblr': {
                    pattern: /^https?:\/\/[\w\-]+\.tumblr\.com\/?.*$/i,
                    message: 'Enter a valid Tumblr URL (username.tumblr.com)',
                    example: 'username.tumblr.com'
                },
                'substack': {
                    pattern: /^https?:\/\/[\w\-]+\.substack\.com\/?.*$/i,
                    message: 'Enter a valid Substack URL (username.substack.com)',
                    example: 'username.substack.com'
                },
                'steam': {
                    pattern: /^https?:\/\/(www\.)?(steamcommunity\.com\/(id|profiles)|store\.steampowered\.com\/(app|sub)|steampowered\.com)\/.+$/i,
                    message: 'Enter a valid Steam URL (steamcommunity.com/id/... or store.steampowered.com/app/...)',
                    example: 'steamcommunity.com/id/username or store.steampowered.com/app/...'
                },
                'etsy': {
                    pattern: /^https?:\/\/(www\.)?etsy\.com\/shop\/.+$/i,
                    message: 'Enter a valid Etsy shop URL (etsy.com/shop/...)',
                    example: 'etsy.com/shop/yourshop'
                },
                'amazon': {
                    pattern: /^https?:\/\/(www\.)?amazon\.(com|co\.\w+)\/.+$/i,
                    message: 'Enter a valid Amazon URL (amazon.com/...)',
                    example: 'amazon.com/...'
                },
                'gumroad': {
                    pattern: /^https?:\/\/(www\.)?gumroad\.com\/[\w]+\/?.*$/i,
                    message: 'Enter a valid Gumroad URL (gumroad.com/username)',
                    example: 'gumroad.com/username'
                },
                'letterboxd': {
                    pattern: /^https?:\/\/(www\.)?letterboxd\.com\/[\w]+\/?.*$/i,
                    message: 'Enter a valid Letterboxd URL (letterboxd.com/username)',
                    example: 'letterboxd.com/username'
                },
                'goodreads': {
                    pattern: /^https?:\/\/(www\.)?goodreads\.com\/(user|author)\/.+$/i,
                    message: 'Enter a valid Goodreads URL (goodreads.com/user/...)',
                    example: 'goodreads.com/user/...'
                },
                'unsplash': {
                    pattern: /^https?:\/\/(www\.)?unsplash\.com\/@[\w\-]+\/?.*$/i,
                    message: 'Enter a valid Unsplash URL (unsplash.com/@username)',
                    example: 'unsplash.com/@username'
                },
                'slack': {
                    pattern: /^https?:\/\/[\w\-]+\.slack\.com\/?.*$/i,
                    message: 'Enter a valid Slack URL (workspace.slack.com)',
                    example: 'workspace.slack.com'
                },
                'kick': {
                    pattern: /^https?:\/\/(www\.)?kick\.com\/[\w]+\/?.*$/i,
                    message: 'Enter a valid Kick URL (kick.com/username)',
                    example: 'kick.com/username'
                },
                'gitlab': {
                    pattern: /^https?:\/\/(www\.)?gitlab\.com\/[\w\-]+\/?.*$/i,
                    message: 'Enter a valid GitLab URL (gitlab.com/username)',
                    example: 'gitlab.com/username'
                },
                'dev-to': {
                    pattern: /^https?:\/\/(www\.)?dev\.to\/[\w]+\/?.*$/i,
                    message: 'Enter a valid DEV.to URL (dev.to/username)',
                    example: 'dev.to/username'
                },
                'stack-overflow': {
                    pattern: /^https?:\/\/(www\.)?stackoverflow\.com\/(users|questions)\/.+$/i,
                    message: 'Enter a valid Stack Overflow URL (stackoverflow.com/users/...)',
                    example: 'stackoverflow.com/users/...'
                },
                'hashnode': {
                    pattern: /^https?:\/\/(www\.)?hashnode\.com\/@[\w]+\/?.*$/i,
                    message: 'Enter a valid Hashnode URL (hashnode.com/@username)',
                    example: 'hashnode.com/@username'
                },
                'artstation': {
                    pattern: /^https?:\/\/(www\.)?artstation\.com\/[\w]+\/?.*$/i,
                    message: 'Enter a valid ArtStation URL (artstation.com/username)',
                    example: 'artstation.com/username'
                },
                'vsco': {
                    pattern: /^https?:\/\/(www\.)?vsco\.co\/[\w]+\/?.*$/i,
                    message: 'Enter a valid VSCO URL (vsco.co/username)',
                    example: 'vsco.co/username'
                },
                'flickr': {
                    pattern: /^https?:\/\/(www\.)?flickr\.com\/photos\/[\w\-]+\/?.*$/i,
                    message: 'Enter a valid Flickr URL (flickr.com/photos/username)',
                    example: 'flickr.com/photos/username'
                },
                'fiverr': {
                    pattern: /^https?:\/\/(www\.)?fiverr\.com\/[\w]+\/?.*$/i,
                    message: 'Enter a valid Fiverr URL (fiverr.com/username)',
                    example: 'fiverr.com/username'
                },
                'trello': {
                    pattern: /^https?:\/\/(www\.)?trello\.com\/b\/.+$/i,
                    message: 'Enter a valid Trello URL (trello.com/b/...)',
                    example: 'trello.com/b/...'
                },
                'gofundme': {
                    pattern: /^https?:\/\/(www\.)?gofundme\.com\/f\/.+$/i,
                    message: 'Enter a valid GoFundMe URL (gofundme.com/f/...)',
                    example: 'gofundme.com/f/...'
                },
                'kickstarter': {
                    pattern: /^https?:\/\/(www\.)?kickstarter\.com\/projects\/.+$/i,
                    message: 'Enter a valid Kickstarter URL (kickstarter.com/projects/...)',
                    example: 'kickstarter.com/projects/...'
                },
                'tidal': {
                    pattern: /^https?:\/\/(www\.)?(tidal\.com|listen\.tidal\.com)\/.+$/i,
                    message: 'Enter a valid TIDAL URL (tidal.com/browse/... or listen.tidal.com/...)',
                    example: 'tidal.com/browse/artist/...'
                },
                'deezer': {
                    pattern: /^https?:\/\/(www\.)?deezer\.com\/.+$/i,
                    message: 'Enter a valid Deezer URL (deezer.com/...)',
                    example: 'deezer.com/artist/...'
                },
                'xing': {
                    pattern: /^https?:\/\/(www\.)?xing\.com\/profile\/[\w\-]+\/?.*$/i,
                    message: 'Enter a valid XING URL (xing.com/profile/username)',
                    example: 'xing.com/profile/username'
                },
                'email': {
                    pattern: /^(mailto:)?[\w.+-]+@[\w.-]+\.\w{2,}$/i,
                    message: 'Enter a valid email address',
                    example: 'your@email.com'
                },
                'phone': {
                    pattern: /^\+\d{10,15}$/,
                    message: 'Enter phone with country code (e.g., +1234567890)',
                    example: '+1234567890'
                },
                'sms': {
                    pattern: /^\+\d{10,15}$/,
                    message: 'Enter phone with country code (e.g., +1234567890)',
                    example: '+1234567890'
                },
            };
            const rule = validationRules[brandId];
            if (!rule) {
                block._urlError = null;
                return true;
            }
            if (!rule.pattern.test(url)) {
                block._urlError = rule.message;
                return false;
            }
            block._urlError = null;
            return true;
        },
        // A draft answers 404 at its address, so while it is one there is nothing to link to.
        visitUrl() {
            return this.bioPage.is_published ? CONFIG.publicBase + '/' + encodeURIComponent(this.bioPage.slug) : null;
        },
        // The button itself says "Copied" with a check for a moment; the toast alone was easy to miss.
        async copyPageUrl() {
            const url = CONFIG.publicBase + '/' + this.bioPage.slug;
            let ok = false;
            try {
                await navigator.clipboard.writeText(url);
                ok = true;
            } catch (e) {
                // Older browsers or a page without clipboard permission: a hidden field and execCommand.
                const field = Object.assign(document.createElement('textarea'), { value: url, readOnly: true });
                field.style.cssText = 'position:fixed;top:-100px;left:0;opacity:0';
                document.body.appendChild(field);
                field.select();
                try { ok = document.execCommand('copy'); } catch (err) { ok = false; }
                field.remove();
            }
            if (!ok) {
                this.showNotification('Could not copy. The address is ' + url, 'error');
                return;
            }
            this.copied = true;
            clearTimeout(this._copiedTimeout);
            this._copiedTimeout = setTimeout(() => { this.copied = false; }, 1600);
            this.showNotification('Link copied: ' + url, 'success');
        },
        /**
         * Get Simple Icons CDN URL for a platform
         * @param {string} platform Platform identifier
         * @param {string|null} color Optional hex color without # (e.g., 'ffffff' for white)
         * @returns {string|null} CDN URL or null if not available
         */
        getSimpleIconUrl(platform, color = null) {
            const mapping = {
                'amazon': 'amazon',
                'amazon-music': 'amazonmusic',
                'apple': 'apple',
                'apple-music': 'applemusic',
                'apple-music-alt': 'applemusic',
                'apple-podcasts': 'applepodcasts',
                'apple-podcasts-alt': 'applepodcasts',
                'artstation': 'artstation',
                'audiomack': 'audiomack',
                'bandcamp': 'bandcamp',
                'behance': 'behance',
                'bereal': 'bereal',
                'bluesky': 'bluesky',
                'bluesky-alt': 'bluesky',
                'buy-me-a-coffee': 'buymeacoffee',
                'cal': 'caldotcom',
                'calendly': 'calendly',
                'cameo': 'cameo',
                'cash-app': 'cashapp',
                'cash-app-btc': 'cashapp',
                'cash-app-dollar': 'cashapp',
                'cash-app-pound': 'cashapp',
                'clubhouse': 'clubhouse',
                'codeberg': 'codeberg',
                'codepen': 'codepen',
                'deezer': 'deezer',
                'dev-to': 'devdotto',
                'discord': 'discord',
                'discogs': 'discogs',
                'discogs-alt': 'discogs',
                'dribbble': 'dribbble',
                'email': 'gmail',
                'email-alt': 'maildotru',
                'etsy': 'etsy',
                'facebook': 'facebook',
                'figma': 'figma',
                'fiverr': 'fiverr',
                'flickr': 'flickr',
                'github': 'github',
                'gitlab': 'gitlab',
                'gofundme': 'gofundme',
                'gog': 'gogdotcom',
                'goodreads': 'goodreads',
                'google-drive': 'googledrive',
                'google-play': 'googleplay',
                'google-podcasts': 'googlepodcasts',
                'google-scholar': 'googlescholar',
                'guilded': 'guilded',
                'gumroad': 'gumroad',
                'hackerrank': 'hackerrank',
                'hashnode': 'hashnode',
                'instagram': 'instagram',
                'itch-io': 'itchdotio',
                'keybase': 'keybase',
                'kick': 'kick',
                'kick-alt': 'kick',
                'kickstarter': 'kickstarter',
                'kit': 'convertkit',
                'ko-fi': 'kofi',
                'last-fm': 'lastdotfm',
                'leetcode': 'leetcode',
                'lemmy': 'lemmy',
                'letterboxd': 'letterboxd',
                'line': 'line',
                'linkedin': 'linkedin',
                'mailchimp': 'mailchimp',
                'mastodon': 'mastodon',
                'matrix': 'matrix',
                'medium': 'medium',
                'meetup': 'meetup',
                'meetup-alt': 'meetup',
                'messenger': 'messenger',
                'microsoft': 'microsoft',
                'mixcloud': 'mixcloud',
                'myanimelist': 'myanimelist',
                'nostr': 'nostr',
                'notion': 'notion',
                'obsidian': 'obsidian',
                'onlyfans': 'onlyfans',
                'opensea': 'opensea',
                'orcid': 'orcid',
                'osu': 'osu',
                'patreon': 'patreon',
                'paypal': 'paypal',
                'pinterest': 'pinterest',
                'pixelfed': 'pixelfed',
                'playstation': 'playstation',
                'product-hunt': 'producthunt',
                'qobuz': 'qobuz',
                'redbubble': 'redbubble',
                'reddit': 'reddit',
                'researchgate': 'researchgate',
                'revolut': 'revolut',
                'signal': 'signal',
                'signal-alt': 'signal',
                'simplex': 'simplex',
                'slack': 'slack',
                'snapchat': 'snapchat',
                'soundcloud': 'soundcloud',
                'spotify': 'spotify',
                'spotify-alt': 'spotify',
                'stack-overflow': 'stackoverflow',
                'steam': 'steam',
                'strava': 'strava',
                'substack': 'substack',
                'telegram': 'telegram',
                'threads': 'threads',
                'threema': 'threema',
                'tidal': 'tidal',
                'tiktok': 'tiktok',
                'trakt': 'trakt',
                'trello': 'trello',
                'tumblr': 'tumblr',
                'twitch': 'twitch',
                'twitter': 'twitter',
                'unsplash': 'unsplash',
                'upwork': 'upwork',
                'venmo': 'venmo',
                'vimeo': 'vimeo',
                'vrchat': 'vrchat',
                'vsco': 'vsco',
                'whatsapp': 'whatsapp',
                'wordpress': 'wordpress',
                'x': 'x',
                'xbox': 'xbox',
                'xing': 'xing',
                'youtube': 'youtube',
                'youtube-alt': 'youtube',
                'youtube-music': 'youtubemusic',
                'zoom': 'zoom',
            };
            const iconName = mapping[platform];
            if (!iconName) return null;
            // No third-party icon host: the local icon in /images/brands is used (see getIconUrl).
            return null;
        },
        /**
         * Get icon URL - tries Simple Icons first, falls back to local
         * @param {string} platform Platform identifier
         * @param {string|null} color Optional color for Simple Icons
         * @returns {string} Icon URL
         */
        getIconUrl(platform, color = null) {
            // Try Simple Icons first
            const simpleUrl = this.getSimpleIconUrl(platform, color);
            if (simpleUrl) return simpleUrl;
            // Fall back to local icons
            return `/images/brands/${platform}.svg?v=20251212`;
        },
        /**
         * Auto-color module: Calculate optimal text color based on background
         * Uses WCAG luminance calculation for accessibility
         */
        getContrastColor(bgColor) {
            if (!bgColor) return '#ffffff';
            // Handle hex colors
            let hex = bgColor;
            if (hex.startsWith('#')) {
                hex = hex.slice(1);
            }
            // Handle shorthand hex
            if (hex.length === 3) {
                hex = hex.split('').map(c => c + c).join('');
            }
            // Handle rgba/rgb
            if (bgColor.startsWith('rgb')) {
                const rgb = bgColor.match(/\d+/g);
                if (rgb && rgb.length >= 3) {
                    const r = parseInt(rgb[0]);
                    const g = parseInt(rgb[1]);
                    const b = parseInt(rgb[2]);
                    const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
                    return luminance > 0.5 ? '#000000' : '#ffffff';
                }
            }
            // Handle gradient - extract first color
            if (bgColor.includes('gradient')) {
                const colorMatch = bgColor.match(/#[a-fA-F0-9]{3,6}/);
                if (colorMatch) {
                    return this.getContrastColor(colorMatch[0]);
                }
                return '#ffffff';
            }
            // Parse hex
            const r = parseInt(hex.substr(0, 2), 16);
            const g = parseInt(hex.substr(2, 2), 16);
            const b = parseInt(hex.substr(4, 2), 16);
            // Calculate relative luminance
            const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
            return luminance > 0.5 ? '#000000' : '#ffffff';
        },
        /**
         * Get recommended colors for a background
         * Returns object with text, subtle, and accent colors
         */
        getRecommendedColors(bgColor) {
            const textColor = this.getContrastColor(bgColor);
            const isLight = textColor === '#000000';
            return {
                text: textColor,
                subtle: isLight ? '#4b5563' : '#9ca3af',
                accent: isLight ? '#3b82f6' : '#60a5fa',
                muted: isLight ? '#6b7280' : '#94a3b8',
                border: isLight ? 'rgba(0,0,0,0.1)' : 'rgba(255,255,255,0.1)'
            };
        },
        /**
         * Check if a color is light
         */
        isLightColor(color) {
            return this.getContrastColor(color) === '#000000';
        },
        /**
         * Auto-apply recommended text color when button background changes
         * Call this when user changes button_bg_color
         */
        autoApplyTextColor(block) {
            if (block.btn_bg_color) {
                block.btn_text_color = this.getContrastColor(block.btn_bg_color);
                this.markBlockDirty(block.id);
            }
        },
        showNotification(message, type = 'info') {
            // One toast element, reused: a burst of messages does not stack up.
            let el = document.getElementById('bio-toast');
            if (!el) {
                el = document.createElement('div');
                el.id = 'bio-toast';
                el.className = 'bio-toast';
                document.body.appendChild(el);
            }
            el.dataset.type = type;
            el.setAttribute('role', type === 'error' ? 'alert' : 'status');
            el.textContent = message;
            clearTimeout(this._toastTimeout);
            this._toastTimeout = setTimeout(() => el.remove(), type === 'error' ? 7000 : 2600);
        },
        async confirmDelete(event) {
            if (!(await confirmDialog({ ...say('deletePage'), danger: true, subject: this.bioPage.title || this.bioPage.slug, anchor: event?.currentTarget }))) return;
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = bioEditorUrl('');
            form.innerHTML = '<input type="hidden" name="_token" value="'+csrf()+'"><input type="hidden" name="_method" value="DELETE">';
            document.body.appendChild(form);
            form.submit();
        }
    };
}
