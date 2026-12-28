// A link or app button without an address does nothing when pressed: the public page leaves it out
// (BioLink::isDeadButton on the server, the same rule), so the editor says so and the preview hides it.
const web = (value) => /^https?:\/\//i.test(String(value ?? '').trim());

export function isDeadButton(block) {
    if (!block) return false;
    if (block.type === 'link') return String(block.url ?? '').trim() === '';
    if (block.type !== 'app') return false;
    const s = block.settings || {};
    return ![s.ios, s.android, s.web, block.url].some(web);
}
