// Which collections are open in the editor's Build list, kept per browser. Collections start closed: a long one
// would otherwise push everything below it off the screen.
export const OPEN_COLLECTIONS_KEY = 'biohop.editor.openCollections';

export function loadOpenCollections(storage) {
    try {
        const value = JSON.parse(storage?.getItem(OPEN_COLLECTIONS_KEY) || '{}');
        return value && typeof value === 'object' && !Array.isArray(value) ? value : {};
    } catch {
        return {};
    }
}

/** A copy of the map with the collection opened or closed (closed ones are dropped, so the map stays small). */
export function withCollection(open, id, isOpen) {
    const next = { ...open };
    if (isOpen) next[id] = true;
    else delete next[id];
    return next;
}

export function saveOpenCollections(storage, open) {
    try {
        storage?.setItem(OPEN_COLLECTIONS_KEY, JSON.stringify(open));
    } catch {
        // Private mode or full storage: the open state lasts for this visit only.
    }
}

const ends = (b) => b.type === 'collection' || b.type === 'divider';

/** Which collection each block is in: a Map from block id to collection id (blocks outside one are left out). */
function owners(blocks) {
    const map = new Map();
    let current = null;
    for (const b of blocks) {
        if (ends(b)) current = b.type === 'collection' ? b.id : null;
        else if (current !== null) map.set(b.id, current);
    }
    return map;
}

/** The entry at an index with, for a closed collection, the blocks hidden in it. */
export function unitAt(blocks, index, open) {
    const unit = [blocks[index]];
    if (blocks[index].type === 'collection' && !open[blocks[index].id]) {
        for (let i = index + 1; i < blocks.length && !ends(blocks[i]); i++) unit.push(blocks[i]);
    }
    return unit;
}

/** A closed collection looks like one entry, so it takes its hidden blocks along when it is moved. */
export function keepTogether(before, after, movedId, open) {
    const at = before.findIndex((b) => String(b.id) === String(movedId));
    if (at < 0) return after;
    const hidden = unitAt(before, at, open).slice(1);
    if (!hidden.length) return after;
    const out = after.filter((b) => !hidden.includes(b));
    out.splice(out.indexOf(before[at]) + 1, 0, ...hidden);
    return out;
}

/** One step up or down in the list as it is seen: a closed collection moves, and is passed, as one entry. Null: no room. */
export function stepOver(blocks, index, step, open) {
    const unit = unitAt(blocks, index, open);
    const rest = blocks.filter((b) => !unit.includes(b));
    let to;
    if (step > 0) {
        if (index >= rest.length) return null;
        to = index + (unit.length > 1 ? unitAt(rest, index, open).length : 1);
    } else {
        if (index === 0) return null;
        to = index - 1;
        const owner = owners(blocks).get(blocks[to].id);
        if (owner !== undefined && !open[owner]) to = blocks.findIndex((b) => b.id === owner);
    }
    rest.splice(to, 0, ...unit);
    return rest;
}

/** Closed collections that took in a block which was outside them: opened, so no block leaves the screen unseen. */
export function toReveal(before, after, open) {
    const was = owners(before);
    return [...new Set([...owners(after)].filter(([id, owner]) => !open[owner] && was.get(id) !== owner).map(([, owner]) => owner))];
}
