// How the editor saves blocks. One save runs at a time; an edit made meanwhile waits for the next one. A block can be
// edited, deleted or moved while its own request is on the way, so an answer never belongs to an object that was
// remembered before the request: it is looked up again by the block's id.
//
// blockSaves() gives the editor these methods (editor.js spreads it), apart from it so tests/js can run them with a server
// that is slow, cuts the line or was changed by another tab.
import { removeById } from './editor-safe.js';
import { tr } from './words.js';

/** A block that the server does not know yet has a time in milliseconds as its id. */
export const TEMPORARY = 1000000000;
const isTemporary = (block) => block.id >= TEMPORARY;
const raw = (value) => globalThis.Alpine?.raw?.(value) ?? value;
const csrf = () => globalThis.document?.head.querySelector('meta[name="csrf-token"]')?.content || '';
/** A word nobody else has. (crypto.randomUUID is missing on a plain http address.) */
const randomWord = () => Array.from(globalThis.crypto.getRandomValues(new Uint8Array(12)), (b) => b.toString(16).padStart(2, '0')).join('');
const TAB = randomWord();
/** Names this tab to the server, so it can tell our own lost answer from a change in another tab. */
export const tabHeader = () => ({ 'X-Editor-Tab': TAB });

/** True when nobody answered: no connection, or a server that is restarting. What was sent may have arrived. */
export function noAnswer(error) {
    return !!error && ([502, 503, 504].includes(error.status)
        || (error.name === 'TypeError' && /fetch|network|load failed|connection/i.test(error.message || '')) || error.name === 'AbortError');
}

/** What to tell a person about a failed action: our own sentence, never the browser's. */
export function failureText(error, otherwise) {
    if (noAnswer(error)) return tr('No connection. Check your internet connection and try again.');
    return error?.name === 'Error' && error.message ? error.message : otherwise;
}

/** The wait before the next attempt while nobody answers: 5 seconds, then twice as long each time, at most a minute. */
export const nextWait = (last) => Math.min(Math.max(last * 2, 5000), 60000);

async function ask(path, method, body) {
    const response = await fetch(window.bioEditorUrl(path), {
        method,
        headers: { ...(body ? { 'Content-Type': 'application/json' } : {}), 'X-CSRF-TOKEN': csrf(), Accept: 'application/json', ...tabHeader() },
        ...(body ? { body: JSON.stringify(body) } : {}),
    });
    return { response, data: await response.json().catch(() => ({})) };
}

function refused(response, data, otherwise) {
    const message = response.status === 419 ? tr('Your session expired. Reload the page and sign in again.') : data.message || otherwise;
    return Object.assign(new Error(message), { status: response.status });
}

export const blockSaves = () => ({
    dirtyBlockIds: new Set(), // blocks that were changed (blockKey() finds the ones nobody marked)
    deletedBlockIds: [],
    conflicts: [], // blocks that another tab changed as well: { id, title, theirs, version }
    _blockSnap: {}, // what the server has, per block id
    _createKeys: {}, // a block that was sent for the first time, by its temporary id: asked again with the same key
    _creating: new Set(),
    _unsure: [], // new blocks that were deleted here while nobody knows whether the server made them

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
    markBlockDirty(blockId) {
        if (blockId && blockId < TEMPORARY) this.dirtyBlockIds.add(blockId);
    },
    /** This block still has something the server does not. One that waits for an answer to "which version?" is left alone. */
    blockPending(block) {
        if (block.is_new || this.conflicts.some((c) => c.id === block.id)) return false;
        return isTemporary(block) || this.dirtyBlockIds.has(block.id) || this.blockKey(raw(block)) !== this._blockSnap[block.id];
    },
    blocksPending() {
        return this.deletedBlockIds.length > 0 || this._unsure.length > 0 || this.blocks.some((b) => this.blockPending(b));
    },
    /** The block in the list and the copies of it that are open in a form. */
    copiesOf(id) {
        return [this.blocks.find((b) => b.id === id), this.editingBlock, this.textEditorBlock].filter((b) => b && b.id === id);
    },
    /** Takes a block out of the page. The server is told by the next save. */
    removeBlock(index) {
        const [block] = this.blocks.splice(index, 1);
        if (!block) return;
        this.blocks.forEach((b, i) => { b.order = i; });
        this.forgetBlock(block.id);
        if (!isTemporary(block)) this.deletedBlockIds.push(block.id);
        // Sent, but the answer never came: it may be on the page. (While it is still on the way, createBlock() sees to it.)
        else if (this._createKeys[block.id] && !this._creating.has(block.id)) this._unsure.push(block);
        this.checkForChanges();
    },
    forgetBlock(id) {
        this.dirtyBlockIds.delete(id);
        this.conflicts = this.conflicts.filter((c) => c.id !== id);
        this.selectedIds = this.selectedIds.filter((x) => x !== id);
    },
    /** Runs one piece of work in the only save lane; what is changed meanwhile is saved right after it. */
    async inSaveLane(work) {
        while (this._saveInFlight) await new Promise((done) => setTimeout(done, 40));
        this._saveInFlight = true;
        try {
            return await work();
        } finally {
            this._saveInFlight = false;
            this.checkForChanges();
            if (this._saveQueued) {
                this._saveQueued = false;
                this.saveBioPage();
            } else {
                this.scheduleAutosave();
            }
        }
    },
    async saveBlocks() {
        const jobs = [...this._unsure, ...this.blocks.filter((b) => this.blockPending(b))].map((b) => this.saveBlock(b));
        const isNew = this.blocks.some((b) => isTemporary(b) && !b.is_new);
        const rejected = (await Promise.allSettled(jobs)).filter((r) => r.status === 'rejected').map((r) => r.reason);
        // nobody answering says more than one refused block
        if (rejected.length) throw rejected.find(noAnswer) || rejected[0];
        // New blocks got real ids: persist the full order once.
        if ((isNew || this._orderDirty) && !(await this.saveBlocksOrder())) {
            throw new Error(this._orderFailMessage || tr('The block order could not be saved'));
        }
    },
    /** Saves one block; true when the server has it as it was when this was called. */
    async saveBlock(block) {
        const id = block.id, key = this.blockKey(raw(block));
        if (isTemporary(block)) return this.createBlock(block, key);
        if (!(await this.updateBlock(block))) return false;
        this._blockSnap[id] = key;
        this.dirtyBlockIds.delete(id); // an edit made meanwhile is found by its content
        return true;
    },
    async createBlock(block, key = this.blockKey(raw(block))) {
        const temporary = block.id;
        this._createKeys[temporary] ??= randomWord();
        this._creating.add(temporary);
        try {
            const { response, data } = await ask('/links', 'POST', { ...raw(block), create_key: this._createKeys[temporary] });
            if (!response.ok) throw refused(response, data, tr('A block could not be saved'));
            this._unsure = this._unsure.filter((b) => b.id !== temporary);
            this.adoptBlock(temporary, data, key);
            this.noteRevision(data.page_updated_at);
            return true;
        } catch (error) {
            const refusal = error.status >= 400 && error.status < 500 && error.status !== 419;
            if (refusal) {
                delete this._createKeys[temporary];
                this._unsure = this._unsure.filter((b) => b.id !== temporary);
            }
            const listed = this.blocks.some((b) => b.id === temporary);
            if (!refusal && !listed && !this._unsure.some((b) => b.id === temporary)) this._unsure.push(block);
            if (!refusal || listed) throw error;
            return true; // refused, and deleted here as well: nothing is left to save
        } finally {
            this._creating.delete(temporary);
        }
    },
    /** The server has made the block: everything that holds it takes the real id. */
    adoptBlock(temporary, data, key) {
        const id = data.block?.id || data.id;
        const inList = this.blocks.find((b) => b.id === temporary);
        const wasOpen = !!inList && this.isCollectionOpen(inList);
        if (wasOpen) this.setCollectionOpen(inList, false);
        for (const copy of this.copiesOf(temporary)) {
            // The list keys its elements by _key, so the real id replacing the temporary one does not make Alpine swap the
            // element, which may be under someone's finger (B-1, H-1).
            copy._key ??= temporary;
            copy.id = id;
            copy.content_version = data.content_version;
        }
        this.selectedIds = this.selectedIds.map((x) => (x === temporary ? id : x));
        if (wasOpen) this.setCollectionOpen(inList, true); // remembered under the id it keeps
        delete this._createKeys[temporary];
        if (!inList) this.deletedBlockIds.push(id); // deleted here while it was on the way
        // It was there already: an earlier answer got lost, and the block may have been edited since it was sent.
        else this._blockSnap[id] = data.existing ? null : key;
    },
    /** False when the block was not saved because it changed or went away elsewhere; that is said on its own. */
    async updateBlock(block) {
        const id = block.id;
        const { response, data } = await ask('/links/' + id, 'PUT', raw(block));
        if (response.status === 404 && data.gone === 'block') {
            this.blockGone(id, tr('“:name” was deleted in another tab, so it is gone here too.', { name: this.getBlockDisplayTitle(block) }));
            return false;
        }
        if (response.status === 409 && data.conflict && data.block) {
            if (data.block.archived_at) {
                this.blockGone(id, tr('“:name” was archived in another tab. You find it under the archived blocks.', { name: this.getBlockDisplayTitle(block) }));
                if (!this.archived.some((a) => a.id === id)) this.archived.unshift(data.block);
            } else {
                this.conflicts = [...this.conflicts.filter((c) => c.id !== id), { id, title: this.getBlockDisplayTitle(block), theirs: data.block, version: data.content_version }];
            }
            return false;
        }
        if (!response.ok) throw refused(response, data, tr('A block could not be saved'));
        // The next save starts from what the server holds now.
        for (const copy of this.copiesOf(id)) copy.content_version = data.content_version;
        this.noteRevision(data.page_updated_at);
        return true;
    },
    blockGone(id, message) {
        removeById(this.blocks, id);
        this.blocks.forEach((b, i) => { b.order = i; });
        this.forgetBlock(id);
        delete this._blockSnap[id];
        this.showNotification(message, 'error');
    },
    /** The member's answer to "this block was also changed in another tab". */
    resolveConflict(conflict, keepMine) {
        this.conflicts = this.conflicts.filter((c) => c.id !== conflict.id);
        const at = this.blocks.findIndex((b) => b.id === conflict.id);
        if (at < 0) return;
        if (keepMine) {
            for (const copy of this.copiesOf(conflict.id)) copy.content_version = conflict.version;
            this.dirtyBlockIds.add(conflict.id);
        } else {
            const theirs = { ...conflict.theirs, content_version: conflict.version, order: at, _key: this.blocks[at]._key ?? conflict.id };
            this.dirtyBlockIds.delete(conflict.id);
            this._blockSnap[conflict.id] = this.blockKey(theirs);
            this.blocks.splice(at, 1, theirs);
        }
        this._autoBlocked = false;
        this.saveBioPage();
    },
    /** Deletes blocks that were removed in the editor. Failed ids stay for the next save. */
    async processDeletions() {
        const ids = [...this.deletedBlockIds];
        const errors = (await Promise.allSettled(ids.map((id) => this.deleteBlockFromServer(id)))).map((r) => r.reason);
        this.deletedBlockIds = this.deletedBlockIds.filter((id) => !ids.includes(id) || errors[ids.indexOf(id)]);
        const failed = errors.filter(Boolean);
        if (!failed.length) return;
        throw failed.find(noAnswer) || new Error(tr('Deleted blocks that could not be removed: :count. Save again to retry.', { count: failed.length }));
    },
    async deleteBlockFromServer(id) {
        const { response, data } = await ask('/links/' + id, 'DELETE');
        // 404: already gone (deleted from another tab), nothing left to retry.
        if (!response.ok && response.status !== 404) throw refused(response, {}, tr('A block could not be deleted'));
        this.noteRevision(data.page_updated_at);
    },
    /** True when the block is in the archive. What was changed in it is saved first, so nothing gets lost with it. */
    async archiveBlock(index, quiet = false) {
        const inList = this.blocks[index];
        if (!inList) return false;
        const id = inList.id;
        const find = () => this.blocks.find((b) => b === inList || b.id === id || b._key === id);
        try {
            return await this.inSaveLane(async () => {
                let block = find();
                if (!block || block.is_new || (this.blockPending(block) && !(await this.saveBlock(block)))) return false;
                block = find(); // it may have its real id only now
                if (!block || this.conflicts.some((c) => c.id === block.id)) return false;
                const { response, data } = await ask('/links/' + block.id + '/archive', 'POST');
                if (response.status === 404 && data.gone === 'block') {
                    this.blockGone(block.id, tr('“:name” was deleted in another tab, so it is gone here too.', { name: this.getBlockDisplayTitle(block) }));
                    return false;
                }
                if (!data.success) throw refused(response, data, tr('Archive failed'));
                // by id: the list may have been reordered while the request was on its way
                removeById(this.blocks, block.id);
                this.blocks.forEach((b, i) => { b.order = i; });
                this.forgetBlock(block.id);
                this.archived.unshift(data.link);
                if (!quiet) this.showNotification(tr('Archived. Restore it any time from the archived list.'), 'success');
                return true;
            });
        } catch (error) {
            this.showNotification(failureText(error, tr('Archive failed')), 'error');
            return false;
        }
    },
    async bulkArchive() {
        const ids = [...this.selectedIds];
        let count = 0;
        for (const id of ids) {
            const at = this.blocks.findIndex((b) => b.id === id || b._key === id);
            if (at < 0) continue;
            // The reason is on screen. The blocks that are left stay selected.
            if (!(await this.archiveBlock(at, true))) return;
            count++;
        }
        this.selectedIds = [];
        if (count) this.showNotification(tr('Blocks archived: :count', { count }), 'success');
    },
});
