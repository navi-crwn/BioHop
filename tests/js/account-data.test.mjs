import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { forgetAccountData, watchSignOut, LOCAL_KEYS, SESSION_KEYS } from '../../resources/js/account-data.js';
import { OPEN_COLLECTIONS_KEY } from '../../resources/js/open-collections.js';

const store = (o) => { const m = new Map(Object.entries(o)); return { keys: () => [...m.keys()], removeItem: (k) => m.delete(k) }; };
const browser = (guest) => {
    let onSubmit;
    return {
        localStorage: store({ [OPEN_COLLECTIONS_KEY]: '{"4":true}', 'bio-autosave': 'off', 'helink-theme': 'dark' }),
        sessionStorage: store({ 'bio-wizard': '{"title":"Kopi"}' }),
        document: { documentElement: { hasAttribute: (a) => guest && a === 'data-guest' }, addEventListener: (_, f) => { onSubmit = f; } },
        submit(action) { onSubmit({ target: { getAttribute: () => action } }); },
    };
};
const kept = (w) => [...w.localStorage.keys(), ...w.sessionStorage.keys()];

test('signing out here removes what belongs to the account and keeps the choices about the device', () => {
    const w = browser(false);
    watchSignOut(w);
    w.submit('http://localhost/bio/kopi/rename');
    assert.equal(kept(w).length, 4);
    w.submit('http://localhost/logout');
    assert.deepEqual(kept(w), ['bio-autosave', 'helink-theme']);
});

test('a page for guests removes it too: the sign-out was at the hub or in another tab', () => {
    const w = browser(true);
    watchSignOut(w);
    assert.deepEqual(kept(w), ['bio-autosave', 'helink-theme']);
});

test('blocked storage is no error', () => {
    assert.doesNotThrow(() => forgetAccountData({ get localStorage() { throw new Error('blocked'); }, get sessionStorage() { throw new Error('blocked'); } }));
});

test('the keys are the ones the pages use', () => {
    assert.deepEqual(LOCAL_KEYS, [OPEN_COLLECTIONS_KEY]);
    const wizard = readFileSync(new URL('../../packages/bio/resources/views/create-wizard.blade.php', import.meta.url), 'utf8');
    for (const k of SESSION_KEYS) assert.ok(wizard.includes(`sessionStorage.setItem('${k}'`));
});
