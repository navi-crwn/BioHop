// A link or app button without an address does nothing when pressed: the public page leaves it out
// (BioLink::isDeadButton on the server, the same rule), so the editor says so and the preview hides it.
const web = (value) => /^https?:\/\//i.test(String(value ?? '').trim());

// A text without words, a contact card without a single detail and a goal without a target show visitors an empty box
// (BioLink::isEmptyBlock, the same rule).
export function isEmptyBlock(block) {
    if (!block) return false;
    const has = (value) => String(value ?? '').replace(/<(?!img)[^>]*>|&nbsp;/gi, '').trim() !== '';
    if (block.type === 'text') return !has(block.content);
    if (block.type === 'vcard') return ![block.vcard_name, block.vcard_phone, block.vcard_email, block.vcard_company].some(has);
    if (block.type === 'goal') return !(Number(block.settings?.target) > 0);
    return false;
}

export function isDeadButton(block) {
    if (!block) return false;
    if (block.type === 'link') return String(block.url ?? '').trim() === '';
    if (block.type !== 'app') return false;
    const s = block.settings || {};
    return ![s.ios, s.android, s.web, block.url].some(web);
}
