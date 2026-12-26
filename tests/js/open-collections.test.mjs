// Run: node --test tests/js/open-collections.test.mjs   (Pest runs it too: tests/Feature/BuildCollectionsCollapsedTest.php)
import test from 'node:test';
import assert from 'node:assert/strict';
import { OPEN_COLLECTIONS_KEY, loadOpenCollections, saveOpenCollections, withCollection } from '../../resources/js/open-collections.js';

const memory = (initial = {}) => {
    const data = { ...initial };
    return { getItem: (k) => (k in data ? data[k] : null), setItem: (k, v) => { data[k] = String(v); }, data };
};

test('collections start closed when nothing is stored', () => {
    assert.deepEqual(loadOpenCollections(memory()), {});
    assert.deepEqual(loadOpenCollections(null), {});
});

test('an opened collection is remembered and comes back after a reload', () => {
    const store = memory();
    let open = withCollection({}, 12, true);
    saveOpenCollections(store, open);
    assert.deepEqual(loadOpenCollections(store), { 12: true });
    open = withCollection(open, 12, false);
    saveOpenCollections(store, open);
    assert.deepEqual(loadOpenCollections(store), {});
});

test('opening one collection leaves the others as they were and does not change the old map', () => {
    const before = { 3: true };
    const after = withCollection(before, 7, true);
    assert.deepEqual(after, { 3: true, 7: true });
    assert.deepEqual(before, { 3: true });
});

test('broken or odd stored values and a storage that throws fall back to all closed', () => {
    assert.deepEqual(loadOpenCollections(memory({ [OPEN_COLLECTIONS_KEY]: '{not json' })), {});
    assert.deepEqual(loadOpenCollections(memory({ [OPEN_COLLECTIONS_KEY]: '[1,2]' })), {});
    assert.deepEqual(loadOpenCollections(memory({ [OPEN_COLLECTIONS_KEY]: 'null' })), {});
    const throwing = { getItem() { throw new Error('denied'); }, setItem() { throw new Error('full'); } };
    assert.deepEqual(loadOpenCollections(throwing), {});
    assert.doesNotThrow(() => saveOpenCollections(throwing, { 1: true }));
});
