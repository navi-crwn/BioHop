// What the editor keeps in the browser for an account: it goes when the person signs out, here or at the hub. Choices about
// the device (theme, automatic saving, the last open section) stay.
export const LOCAL_KEYS = ['biohop.editor.openCollections'];
export const SESSION_KEYS = ['bio-wizard'];

export function forgetAccountData(w = window) {
    try { LOCAL_KEYS.forEach((k) => w.localStorage.removeItem(k)); } catch { /* storage blocked: nothing was kept */ }
    try { SESSION_KEYS.forEach((k) => w.sessionStorage.removeItem(k)); } catch { /* the same */ }
}

/** Signed out here (the form in the account menu), or a page for guests: the sign-out was at the hub or in another tab. */
export function watchSignOut(w = window) {
    if (w.document.documentElement.hasAttribute('data-guest')) forgetAccountData(w);
    w.document.addEventListener('submit', (e) => {
        if (/\/logout$/.test(e.target?.getAttribute?.('action') || '')) forgetAccountData(w);
    }, true);
}
