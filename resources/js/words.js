// The words of the scripts in the member's language. The page brings them as JSON (partials/script-words.blade.php);
// without it, or for a sentence it does not have, the English text itself is used.
//
//   tr('Move :name', { name: 'Shop' })   in a script
//   $tr('Move :name', { name: 'Shop' })  in an Alpine expression of a template
//
// Every sentence must stand here as a plain string: scripts/script-words.php collects them for the page.
let words;
export function tr(text, values = {}) {
    words ??= JSON.parse(globalThis.document?.getElementById('script-words')?.textContent || '{}');
    return String(words[text] ?? text).replace(/:([a-z]+)/g, (m, k) => (k in values ? values[k] : m));
}
