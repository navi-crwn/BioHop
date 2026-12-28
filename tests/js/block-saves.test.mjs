import test from 'node:test';
import assert from 'node:assert/strict';
import { blockSaves, failureText, nextWait, noAnswer } from '../../resources/js/block-saves.js';

const clone = (v) => JSON.parse(JSON.stringify(v));
const later = () => new Promise((done) => setTimeout(done));

// A server with the rules of BioLinkController: one block per create_key, a version per block, 409 with the block as it is
// now, 404 for a deleted one. hold() stops the answers, cut makes the answer (not the request) get lost.
function server(blocks = []) {
    const s = {
        rows: new Map(blocks.map((b) => [b.id, clone(b)])), version: new Map(), keys: new Map(), next: 100, cut: 0, down: false, log: [],
        waiting: [], held: false,
        v: (id) => 'v' + (s.version.get(id) || 1),
        change(id, patch) { Object.assign(s.rows.get(id), patch); s.version.set(id, (s.version.get(id) || 1) + 1); },
        hold() { s.held = true; }, release() { s.held = false; s.waiting.splice(0).forEach((go) => go()); },
    };
    globalThis.window = { bioEditorUrl: (path) => path };
    globalThis.fetch = async (path, { method, body }) => {
        if (s.down) throw new TypeError('Failed to fetch');
        const [, , id, action] = path.split('/');
        const data = body ? JSON.parse(body) : {};
        s.log.push(method + ' ' + path);
        const answer = (status, json) => ({ ok: status < 400, status, json: async () => json });
        let out;
        const row = s.rows.get(Number(id));
        if (method === 'POST' && !id) {
            const known = s.keys.get(data.create_key);
            const { create_key, _key, ...rest } = data;
            if (!known) { s.next++; s.rows.set(s.next, { ...rest, id: s.next }); s.keys.set(create_key, s.next); }
            const made = known || s.next;
            out = data.title === 'bad' ? answer(422, { message: 'Refused' }) : answer(200, { block: { id: made }, existing: !!known, content_version: s.v(made) });
            if (data.title === 'bad') { s.rows.delete(made); s.keys.delete(create_key); }
        } else if (!row) {
            out = answer(404, { gone: 'block', message: 'x' });
        } else if (action === 'archive') {
            out = answer(200, { success: true, link: clone(row) }); s.rows.delete(row.id);
        } else if (method === 'DELETE') {
            s.rows.delete(row.id); out = answer(200, {});
        } else if (data.content_version && data.content_version !== s.v(row.id)) {
            out = answer(409, { conflict: true, block: clone(row), content_version: s.v(row.id) });
        } else {
            const { content_version, _key, ...rest } = data;
            s.change(row.id, rest); out = answer(200, { content_version: s.v(row.id) });
        }
        if (s.held) await new Promise((go) => s.waiting.push(go));
        if (s.cut > 0) { s.cut--; throw new TypeError('Failed to fetch'); }
        return out;
    };
    return s;
}

// The parts of the editor that blockSaves relies on, as short as they can be.
function editor(s) {
    const blocks = [...s.rows.values()].map((b) => ({ ...clone(b), content_version: s.v(b.id) }));
    const e = {
        blocks, archived: [], selectedIds: [], editingBlock: null, textEditorBlock: null, notes: [], errors: [], orders: 0,
        _saveInFlight: false, _saveQueued: false, _orderDirty: false,
        ...blockSaves(),
        isCollectionOpen: () => false, setCollectionOpen() {}, checkForChanges() {}, scheduleAutosave() {}, noteRevision() {},
        getBlockDisplayTitle: (b) => b.title, showNotification: (text) => e.notes.push(text),
        async saveBlocksOrder() { e.orders++; return true; },
        async saveBioPage() {
            if (e._saveInFlight) { e._saveQueued = true; return; }
            e._saveInFlight = true;
            try { await e.processDeletions(); await e.saveBlocks(); await e.processDeletions(); } catch (error) { e.errors.push(error); }
            e._saveInFlight = false;
        },
    };
    blocks.forEach((b) => { e._blockSnap[b.id] = e.blockKey(b); });
    return e;
}
const temporary = (title) => ({ id: Date.now() + Math.floor(Math.random() * 1e6), type: 'header', title });
const onServer = (s) => [...s.rows.values()].map((b) => b.title);

test('a new block that is deleted while the server makes it goes from the server too', async () => {
    const s = server(), e = editor(s);
    e.blocks.push(temporary('New'));
    s.hold();
    const saving = e.saveBioPage();
    await later();
    e.removeBlock(0);
    s.release();
    await saving;
    assert.deepEqual(onServer(s), []);
    assert.equal(e.blocksPending(), false);
});

test('an edit of a new block while its first save is on the way is kept, and the block stays one block', async () => {
    const s = server(), e = editor(s);
    e.blocks.push(temporary('First'));
    e.editingBlock = clone(e.blocks[0]); // the form is open on a copy
    e.textEditorBlock = clone(e.blocks[0]);
    e.selectedIds = [e.blocks[0].id];
    s.hold();
    const saving = e.saveBioPage();
    await later();
    s.release();
    await saving;
    assert.equal(e.editingBlock.id, 101);
    assert.ok(e.blocks[0]._key >= 1000000000); // the list still knows the element by its first id
    assert.equal(e.textEditorBlock.id, 101);
    assert.deepEqual(e.selectedIds, [101]);
    // and the other order: the edit is in the list before the answer comes
    e.blocks.push(temporary('Second'));
    s.hold();
    const again = e.saveBioPage();
    await later();
    e.blocks[1] = { ...clone(e.blocks[1]), title: 'Second, edited' };
    s.release();
    await again;
    assert.equal(e.blocksPending(), true);
    await e.saveBioPage();
    assert.deepEqual(onServer(s), ['First', 'Second, edited']);
    assert.equal(e.blocksPending(), false);
    assert.equal(e.orders, 2);
});

test('a lost answer to "create" does not make the block twice, also when it was edited or deleted meanwhile', async () => {
    const s = server(), e = editor(s);
    e.blocks.push(temporary('Once'));
    s.cut = 1;
    await e.saveBioPage();
    assert.ok(noAnswer(e.errors[0]));
    assert.equal(e.blocksPending(), true);
    e.blocks[0].title = 'Once, edited';
    await e.saveBioPage();
    await e.saveBioPage();
    assert.deepEqual(onServer(s), ['Once, edited']);

    e.blocks.push(temporary('Gone'));
    s.cut = 1;
    await e.saveBioPage();
    e.removeBlock(1);
    assert.equal(e.blocksPending(), true);
    await e.saveBioPage();
    assert.deepEqual(onServer(s), ['Once, edited']);
    assert.equal(e.blocksPending(), false);
});

test('a refused new block that was deleted meanwhile leaves nothing to save', async () => {
    const s = server(), e = editor(s);
    e.blocks.push(temporary('bad'));
    await e.saveBioPage();
    assert.equal(e.errors[0].message, 'Refused');
    e.removeBlock(0);
    assert.equal(e.blocksPending(), false);
});

test('two edits in a row are saved with the version of the first answer', async () => {
    const s = server([{ id: 1, title: 'A' }]), e = editor(s);
    e.blocks[0].title = 'B';
    s.hold();
    const saving = e.saveBioPage();
    await later();
    e.blocks[0] = { ...clone(e.blocks[0]), title: 'C' }; // the form was saved: another object with the same id
    s.release();
    await saving;
    await e.saveBioPage();
    assert.deepEqual(onServer(s), ['C']);
    assert.deepEqual(e.conflicts, []);
});

test('a block that another tab changed is not overwritten: the member chooses, the other blocks are saved', async () => {
    const start = [{ id: 1, title: 'A' }, { id: 2, title: 'X' }];
    for (const mine of [true, false]) {
        const s = server(start), e = editor(s);
        s.change(1, { title: 'Theirs' });
        e.blocks[0].title = 'Mine';
        e.blocks[1].title = 'Y';
        await e.saveBioPage();
        assert.deepEqual(onServer(s), ['Theirs', 'Y']);
        assert.equal(e.conflicts.length, 1);
        assert.equal(e.conflicts[0].title, 'Mine');
        assert.equal(e.blocksPending(), false); // nothing is asked again until the member chose
        assert.equal(e.errors.length, 0);
        e.resolveConflict(e.conflicts[0], mine);
        while (e._saveInFlight) await later();
        assert.deepEqual(onServer(s), [mine ? 'Mine' : 'Theirs', 'Y']);
        assert.equal(e.blocks[0].title, mine ? 'Mine' : 'Theirs');
        assert.equal(e.conflicts.length, 0);
        assert.equal(e.blocksPending(), false);
    }
});

test('a block that was deleted in another tab leaves the list, is named once and stops nothing', async () => {
    const s = server([{ id: 1, title: 'A' }, { id: 2, title: 'X' }]), e = editor(s);
    s.rows.delete(1);
    e.blocks[0].title = 'Edited';
    e.blocks[1].title = 'Y';
    await e.saveBioPage();
    assert.deepEqual(e.blocks.map((b) => b.id), [2]);
    assert.equal(e.notes.length, 1);
    assert.match(e.notes[0], /“Edited” was deleted in another tab/);
    assert.equal(e.errors.length, 0);
    assert.deepEqual(onServer(s), ['Y']);
});

test('a block that was archived in another tab moves to the archived list', async () => {
    const s = server([{ id: 1, title: 'A' }]), e = editor(s);
    s.change(1, { archived_at: '2026-12-01' });
    e.blocks[0].title = 'Edited';
    await e.saveBioPage();
    assert.equal(e.blocks.length, 0);
    assert.deepEqual(e.archived.map((b) => b.id), [1]);
});

test('archiving saves the last edit first', async () => {
    const s = server([{ id: 1, title: 'A' }]), e = editor(s);
    e.blocks[0].title = 'Edited';
    assert.equal(await e.archiveBlock(0), true);
    assert.equal(e.archived[0].title, 'Edited');
    // a block that has no id yet is made, not thrown away
    e.blocks.push(temporary('New'));
    assert.equal(await e.archiveBlock(0), true);
    assert.equal(e.archived[0].title, 'New');
});

test('archiving many counts what was archived and stops at the first that was not', async () => {
    const s = server([{ id: 1, title: 'A' }, { id: 2, title: 'B' }, { id: 3, title: 'C' }]), e = editor(s);
    s.down = true;
    e.selectedIds = [1, 2, 3];
    await e.bulkArchive();
    assert.equal(e.blocks.length, 3);
    assert.deepEqual(e.selectedIds, [1, 2, 3]);
    assert.deepEqual(e.notes, ['No connection. Check your internet connection and try again.']);
    s.down = false;
    await e.bulkArchive();
    assert.equal(e.archived.length, 3);
    assert.equal(e.notes.at(-1), 'Blocks archived: 3');
});

test('a deletion that did not arrive is kept for the next save', async () => {
    const s = server([{ id: 1, title: 'A' }]), e = editor(s);
    s.down = true;
    e.removeBlock(0);
    await e.saveBioPage();
    assert.deepEqual(e.deletedBlockIds, [1]);
    s.down = false;
    await e.saveBioPage();
    assert.deepEqual(onServer(s), []);
    assert.deepEqual(e.deletedBlockIds, []);
});

test('the browser\'s own words are never shown', () => {
    assert.match(failureText(new TypeError('Failed to fetch'), 'x'), /^No connection/);
    assert.match(failureText(new TypeError('NetworkError when attempting to fetch resource.'), 'x'), /^No connection/);
    assert.match(failureText(new TypeError('Load failed'), 'x'), /^No connection/);
    assert.equal(failureText(new TypeError("Cannot read properties of null (reading 'id')"), 'Archive failed'), 'Archive failed');
    assert.equal(failureText(new SyntaxError('Unexpected token <'), 'Archive failed'), 'Archive failed');
    assert.equal(failureText(new Error('The file is too large.'), 'x'), 'The file is too large.');
    assert.equal(noAnswer(Object.assign(new Error('x'), { status: 503 })), true);
    assert.equal(noAnswer(Object.assign(new Error('x'), { status: 422 })), false);
});

test('attempts come at growing distances, at most a minute apart', () => {
    const waits = [];
    for (let w = 0, i = 0; i < 6; i++) waits.push((w = nextWait(w)));
    assert.deepEqual(waits, [5000, 10000, 20000, 40000, 60000, 60000]);
});
