// The hours in a link's rules ("9 to 17") are read in one time zone per link, settings.rules_timezone. A link that has
// hours but no zone is from before it was stored: the server reads those in `fallback` (UTC), so that is what is shown
// until the member picks another. Hours set for the first time start in the zone of this browser.
const filled = (value) => value !== '' && value !== null && value !== undefined;

export const hasHours = (settings) => ((settings || {}).rules || []).some((r) => filled(r.from) || filled(r.to));

export function browserZone() {
    try { return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'; } catch (e) { return 'UTC'; }
}

export const zoneOf = (settings, fallback = 'UTC') => (settings || {}).rules_timezone || fallback;

/** The zone to store when a rule changes from `before` to `after`; undefined: leave it as it is. */
export function zoneToStore(before, after, browser = browserZone()) {
    return !hasHours(before) && hasHours(after) && !(after || {}).rules_timezone ? browser : undefined;
}

export function zoneList(...always) {
    let all = [];
    try { all = Intl.supportedValuesOf('timeZone'); } catch (e) { /* an older browser: only the zones that matter here */ }
    return [...new Set(['UTC', ...always.filter(Boolean), ...all])].sort();
}
