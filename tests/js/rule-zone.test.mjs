import test from 'node:test';
import assert from 'node:assert/strict';
import { hasHours, zoneList, zoneOf, zoneToStore } from '../../resources/js/rule-zone.js';

const rule = (from, to) => ({ rules: [{ from, to, url: 'https://example.com' }] });

test('hours set for the first time are stored with the zone of the browser', () => {
    assert.equal(zoneToStore(rule('', ''), rule('9', ''), 'Asia/Jakarta'), 'Asia/Jakarta');
    assert.equal(zoneToStore({}, rule(0, ''), 'Asia/Jakarta'), 'Asia/Jakarta');
});

test('hours from before the zone was stored stay in the zone they ran in', () => {
    assert.equal(zoneToStore(rule(9, 17), rule(10, 17), 'Asia/Jakarta'), undefined);
    assert.equal(zoneOf(rule(9, 17)), 'UTC');
    assert.equal(zoneOf({ ...rule(9, 17), rules_timezone: 'Europe/Berlin' }), 'Europe/Berlin');
});

test('a zone that is picked is not replaced, and is always in the list', () => {
    assert.equal(zoneToStore(rule('', ''), { ...rule(9, 17), rules_timezone: 'Europe/Berlin' }, 'Asia/Jakarta'), undefined);
    assert.ok(zoneList('Asia/Calcutta').includes('Asia/Calcutta'));
    assert.ok(zoneList().includes('UTC'));
    assert.equal(hasHours(rule(null, '')), false);
});
