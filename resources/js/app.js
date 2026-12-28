import './bootstrap';
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import Sortable from 'sortablejs';
import modal from './modal';
import manageRow from './manage';
import installInlineActions from './inline-actions';
import './turnstile';
import './showcase';
import './lazy-libs';
import { tr } from './words';
import { watchSignOut } from './account-data';

Alpine.plugin(collapse);
Alpine.plugin(modal);
Alpine.data('manageRow', manageRow);
Alpine.magic('tr', () => tr);
window.Alpine = Alpine;
window.Sortable = Sortable;
// The colour palette picker in the sidebar (hop_palette cookie, see hop-prefs.js): mark the current one, switch on click.
const markPalette = () => {
    const now = window.hopPrefs ? window.hopPrefs.palette() : 'classic';
    document.querySelectorAll('[data-palette-choice]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.paletteChoice === now ? 'true' : 'false'));
};
markPalette();
document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-palette-choice]');
    if (!b || !window.hopPrefs) return;
    window.hopPrefs.setPalette(b.dataset.paletteChoice);
    markPalette();
});
// data-call="fn" buttons call window.fn without inline on* handlers (CSP).
installInlineActions();
watchSignOut();
// Two frames later, so inline scripts in blade templates have run before Alpine starts.
requestAnimationFrame(() => requestAnimationFrame(() => Alpine.start()));

// CSRF for every axios request from the editor.
const token = document.head.querySelector('meta[name="csrf-token"]');
if (token && window.axios) {
    window.axios.defaults.headers.common['X-CSRF-TOKEN'] = token.content;
}
