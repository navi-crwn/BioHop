// Run: node --test tests/js/open-collections.test.mjs   (Pest runs it too: tests/Feature/BuildCollectionsCollapsedTest.php)
import test from 'node:test';
import assert from 'node:assert/strict';
import { OPEN_COLLECTIONS_KEY, loadOpenCollections, saveOpenCollections, withCollection, keepTogether, stepOver, toReveal } from '../../resources/js/open-collections.js';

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

const list = (s) => s.split(' ').map((id) => ({ id, type: id[0] === 'C' ? 'collection' : id[0] === 'D' ? 'divider' : 'link' }));
const ids = (blocks) => blocks && blocks.map((b) => b.id).join(' ');
const order = (blocks, s) => s.split(' ').map((id) => blocks.find((b) => b.id === id));

test('a closed collection that is dragged takes its hidden blocks along, an open one moves alone', () => {
    const before = list('x C1 a b D1 y');
    const after = order(before, 'x a b D1 C1 y');
    assert.equal(ids(keepTogether(before, after, 'C1', {})), 'x D1 C1 a b y');
    assert.equal(ids(keepTogether(before, after, 'C1', { C1: true })), 'x a b D1 C1 y');
    assert.equal(ids(keepTogether(before, order(before, 'C1 a b D1 x y'), 'x', {})), 'C1 a b D1 x y');
});

test('one step with the keyboard passes closed collections as one entry', () => {
    const blocks = list('x C1 a b C2 c D1 y');
    assert.equal(ids(stepOver(blocks, 1, 1, {})), 'x C2 c C1 a b D1 y');
    assert.equal(ids(stepOver(blocks, 4, -1, {})), 'x C2 c C1 a b D1 y');
    assert.equal(ids(stepOver(blocks, 0, 1, {})), 'C1 x a b C2 c D1 y');
    assert.equal(ids(stepOver(blocks, 1, 1, { C1: true })), 'x a C1 b C2 c D1 y');
    assert.equal(stepOver(blocks, 0, -1, {}), null);
    assert.equal(stepOver(blocks, 7, 1, {}), null);
    assert.equal(stepOver(list('x C1 a'), 1, 1, {}), null);
});

test('a closed collection that took in another block is opened, others stay closed', () => {
    const before = list('x C1 a D1 C2 b');
    assert.deepEqual(toReveal(before, order(before, 'C1 x a D1 C2 b'), {}), ['C1']);
    assert.deepEqual(toReveal(before, order(before, 'x C2 b C1 a D1'), {}), []);
    assert.deepEqual(toReveal(before, order(before, 'C1 x a D1 C2 b'), { C1: true }), []);
});
