// Text block HTML in the editor. block.content is stored HTML: it is parsed inertly (DOMParser runs no script and loads
// no image) and rebuilt from an allowlist, the same rules as sanitizeHtml() in the preview and SafeContent::html() on the
// public page. Never give block.content to innerHTML directly: a detached <img onerror> still runs.

const TAGS = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'small', 'sub', 'sup', 'span', 'div', 'a', 'ul', 'ol', 'li',
    'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'code', 'pre', 'hr', 'img'];
const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'template', 'svg', 'math'];
const okUrl = (v, schemes) => /^\/(?![\/\\])/.test(v) || schemes.includes((v.match(/^([a-z][a-z0-9+.-]*):/i) || [])[1]?.toLowerCase());

function parse(html) {
    return new DOMParser().parseFromString(String(html ?? ''), 'text/html');
}

function clean(src, out, doc) {
    for (const node of src.childNodes) {
        if (node.nodeType === 3) { out.appendChild(doc.createTextNode(node.textContent)); continue; }
        if (node.nodeType !== 1) continue;
        const tag = node.tagName.toLowerCase();
        if (DROP.includes(tag)) continue;
        if (!TAGS.includes(tag)) { clean(node, out, doc); continue; }
        const el = doc.createElement(tag);
        const href = (node.getAttribute('href') || '').replace(/[\x00-\x20]/g, '');
        const srcAttr = (node.getAttribute('src') || '').replace(/[\x00-\x20]/g, '');
        if (tag === 'a' && href && okUrl(href, ['http', 'https', 'mailto', 'tel'])) {
            el.setAttribute('href', href);
            el.setAttribute('target', '_blank');
            el.setAttribute('rel', 'nofollow noreferrer noopener');
        }
        if (tag === 'img') {
            if (!srcAttr || !okUrl(srcAttr, ['http', 'https'])) continue;
            el.setAttribute('src', srcAttr);
            el.setAttribute('alt', node.getAttribute('alt') || '');
        }
        if (node.getAttribute('title')) el.setAttribute('title', node.getAttribute('title'));
        out.appendChild(el);
        clean(node, el, doc);
    }
    return out;
}

// The allowlisted HTML of a text block, safe to put into the rich-text editor.
export function sanitizeHtml(html) {
    if (!html) return '';
    const doc = parse(html);
    const wrap = document.createElement('div');
    clean(doc.body, wrap, document);
    return wrap.innerHTML;
}

// The plain text of a text block (block titles in the list), without building live elements.
export function plainText(html) {
    if (!html) return '';
    const doc = parse(html);
    doc.querySelectorAll(DROP.join(',')).forEach((el) => el.remove());
    return (doc.body.textContent || '').replace(/\s+/g, ' ').trim();
}
