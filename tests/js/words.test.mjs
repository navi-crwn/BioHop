import test from 'node:test';
import assert from 'node:assert/strict';

test('a sentence is shown in the language of the page, with its values; one without a translation stays English', async () => {
    globalThis.document = { getElementById: (id) => (id === 'script-words' ? { textContent: '{"Move :name":"Pindahkan :name"}' } : null) };
    const { tr } = await import('../../resources/js/words.js');
    assert.equal(tr('Move :name', { name: 'Toko' }), 'Pindahkan Toko');
    assert.equal(tr('Not translated: :count', { count: 0 }), 'Not translated: 0');
    assert.equal(tr('Move :name'), 'Pindahkan :name');
    delete globalThis.document;
});
