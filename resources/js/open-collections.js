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
