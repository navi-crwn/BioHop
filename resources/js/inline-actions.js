// Delegated replacements for inline on* attributes, so pages work under a CSP
// without 'unsafe-inline' for event handlers (script-src-attr 'none').
//
//   data-confirm="Message"           on a form (submit) or a button/link (click); with data-confirm-title,
//                                    data-confirm-danger, data-confirm-subject="name of the thing", data-confirm-ok
//   data-autosubmit                  on a form control: submit its form on change
//   data-nav="?period={value}"       on a select: go to the URL with its value
//   data-call="fnName"               on a clickable: call window.fnName(...data-args)
//   data-args='["a", 1]'             JSON array of arguments for data-call
//   data-show / data-hide="#id"      on a clickable: show or hide an element
//   data-hide-self-on-backdrop       on an overlay: hide it when its backdrop is clicked
//   data-toggle-class="name"         on a clickable: toggle a class on itself
//   data-copy-from="#id"             on a button: copy that input's value
//   data-copy-text="text"            on a button: copy this text (with data-copied-text for the confirmation)
//   data-toggle-dark                 on a button: toggle dark mode and remember it
//   data-prompt-password="Question"  on a button in a form: ask for the password, then submit
//   data-reload                      on a button: reload the page
//   data-fallback="hide"             on an img: hide it when it fails to load
//   data-fallback-src="url"          on an img: swap to this image when it fails to load

import { tr } from './words';
import { confirmDialog, promptDialog } from './dialogs';

function handleImageError(img) {
    if (!(img instanceof HTMLImageElement) || img.dataset.fallbackDone) return;
    if (img.dataset.fallbackSrc) {
        img.dataset.fallbackDone = '1';
        img.src = img.dataset.fallbackSrc;
    } else if (img.dataset.fallback === 'hide') {
        img.style.display = 'none';
    }
}

function copyText(button, text) {
    // Kept as nodes, so an icon button gets its icon back after the "Copied" text.
    const original = [...button.childNodes].map((node) => node.cloneNode(true));
    navigator.clipboard?.writeText(text).then(() => {
        button.textContent = button.dataset.copiedText || tr('Copied');
        setTimeout(() => button.replaceChildren(...original), 2000);
    });
}

// An overlay with role="dialog" that data-show opens: the page behind it can be reached neither by keyboard nor by a screen
// reader (inert), Escape closes it, and the focus goes in and comes back to what opened it.
function openOverlay(box) {
    if (!box || !box.classList.contains('hidden')) return;
    box.classList.remove('hidden');
    if (box.getAttribute('role') !== 'dialog') return;
    const opener = document.activeElement;
    const behind = [...box.parentElement.children].filter((el) => el !== box && !el.inert && !/^(SCRIPT|STYLE)$/.test(el.tagName));
    behind.forEach((el) => { el.inert = true; });
    const onKey = (e) => { if (e.key === 'Escape') closeOverlay(box); };
    document.addEventListener('keydown', onKey);
    box.onOverlayClosed = () => {
        document.removeEventListener('keydown', onKey);
        behind.forEach((el) => { el.inert = false; });
        opener?.focus?.();
    };
    box.querySelector('[data-hide]')?.focus();
}

function closeOverlay(box) {
    box?.classList.add('hidden');
    box?.onOverlayClosed?.();
    if (box) box.onOverlayClosed = null;
}

export default function installInlineActions(root = document) {
    // Image errors do not bubble, but they can be caught on the way down.
    root.addEventListener('error', (e) => handleImageError(e.target), true);
    // Images that failed before this script loaded.
    root.querySelectorAll('img[data-fallback], img[data-fallback-src]').forEach((img) => {
        if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) handleImageError(img);
    });

    // data-confirm asks through the shared dialog (dialogs.js: HopUI, or the browser's own until the hub serves it).
    // The answer comes later, so the first submit or click is stopped and repeated once the member says yes.
    const ask = (el, anchor) => confirmDialog({
        title: el.dataset.confirmTitle || '',
        message: el.dataset.confirm,
        danger: el.hasAttribute('data-confirm-danger'),
        subject: el.dataset.confirmSubject || '',
        ok: el.dataset.confirmOk || undefined,
        anchor: anchor || el,
    });

    root.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) return;
        if (form.dataset.confirmed) {
            delete form.dataset.confirmed;
            return;
        }
        e.preventDefault();
        e.stopImmediatePropagation();
        const submitter = e.submitter instanceof HTMLElement ? e.submitter : null;
        ask(form, submitter).then((yes) => {
            if (!yes) return;
            form.dataset.confirmed = '1';
            if (typeof form.requestSubmit === 'function') form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
            else form.submit();
        });
    }, true);

    root.addEventListener('change', (e) => {
        const el = e.target;
        if (!(el instanceof HTMLElement)) return;
        if (el.hasAttribute('data-autosubmit') && el.form) {
            el.form.submit();
        } else if (el.dataset.nav) {
            window.location.href = el.dataset.nav.replace('{value}', encodeURIComponent(el.value));
        }
    });

    root.addEventListener('click', (e) => {
        if (!(e.target instanceof Element)) return;

        const backdrop = e.target.closest('[data-hide-self-on-backdrop]');
        if (backdrop && e.target === backdrop) {
            closeOverlay(backdrop);
            return;
        }

        const confirmEl = e.target.closest('[data-confirm]:not(form)');
        if (confirmEl) {
            if (confirmEl.dataset.confirmed) {
                delete confirmEl.dataset.confirmed;
            } else {
                e.preventDefault();
                e.stopImmediatePropagation();
                ask(confirmEl).then((yes) => {
                    if (!yes) return;
                    confirmEl.dataset.confirmed = '1';
                    confirmEl.click();
                });
                return;
            }
        }

        const el = e.target.closest('[data-call], [data-show], [data-hide], [data-toggle-class], [data-copy-from], [data-copy-text], [data-toggle-dark], [data-prompt-password], [data-reload]');
        if (!el) return;

        if (el.hasAttribute('data-reload')) window.location.reload();
        if (el.dataset.promptPassword && el.form) {
            const form = el.form;
            promptDialog({ title: el.dataset.promptPassword, type: 'password', anchor: el }).then((password) => {
                const field = form.querySelector('input[name="password"]');
                if (password && field) {
                    field.value = password;
                    // requestSubmit() fires submit, so the form's data-confirm still asks first.
                    form.requestSubmit();
                }
            });
        }

        if (el.dataset.show) openOverlay(document.querySelector(el.dataset.show));
        if (el.dataset.hide) closeOverlay(document.querySelector(el.dataset.hide));
        if (el.dataset.toggleClass) el.classList.toggle(el.dataset.toggleClass);
        if (el.dataset.copyFrom) copyText(el, document.querySelector(el.dataset.copyFrom)?.value ?? '');
        if (el.dataset.copyText) copyText(el, el.dataset.copyText);
        if (el.hasAttribute('data-toggle-dark')) {
            const dark = document.documentElement.classList.toggle('dark');
            // the family cookie hop_theme and the old key (resources/js/hop-prefs.js, printed in the page head)
            if (window.hopPrefs) window.hopPrefs.setTheme(dark);
            else try { localStorage.setItem('helink-theme', dark ? 'dark' : 'light'); } catch (err) { /* storage blocked */ }
        }
        if (el.dataset.call) {
            const fn = window[el.dataset.call];
            if (typeof fn === 'function') {
                let args = [];
                try { args = el.dataset.args ? JSON.parse(el.dataset.args) : []; } catch (err) { args = []; }
                fn.apply(el, args);
            } else if (el.dataset.fallbackHref) {
                window.location.href = el.dataset.fallbackHref;
            }
        }
    });
}
