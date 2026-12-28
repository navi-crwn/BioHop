import test from 'node:test';
import assert from 'node:assert/strict';
import { isDeadButton, isEmptyBlock } from '../../resources/js/block-address.js';

test('a link without an address is a dead button', () => {
    assert.equal(isDeadButton({ type: 'link', url: '' }), true);
    assert.equal(isDeadButton({ type: 'link', url: null }), true);
    assert.equal(isDeadButton({ type: 'link', url: '  ' }), true);
    assert.equal(isDeadButton({ type: 'link', url: 'https://example.com' }), false);
    assert.equal(isDeadButton({ type: 'link', url: 'mailto:a@example.com' }), false);
});

test('an app button needs one of its addresses', () => {
    assert.equal(isDeadButton({ type: 'app', url: null, settings: { ios: '', android: null, web: '' } }), true);
    assert.equal(isDeadButton({ type: 'app', settings: { android: 'https://play.google.com/store/apps/details?id=x' } }), false);
    assert.equal(isDeadButton({ type: 'app', url: 'https://app.example' }), false);
});

test('other blocks never are', () => {
    assert.equal(isDeadButton({ type: 'product', url: null }), false);
    assert.equal(isDeadButton(null), false);
});

test('a text, a contact card or a goal with nothing in it is empty', () => {
    assert.equal(isEmptyBlock({ type: 'text', content: '<p>&nbsp;<br></p>' }), true);
    assert.equal(isEmptyBlock({ type: 'text', content: '<b>Halo</b>' }), false);
    assert.equal(isEmptyBlock({ type: 'text', content: '<img src="https://example.com/a.png">' }), false);
    assert.equal(isEmptyBlock({ type: 'vcard', vcard_name: ' ', vcard_phone: null }), true);
    assert.equal(isEmptyBlock({ type: 'vcard', vcard_email: 'a@example.com' }), false);
    assert.equal(isEmptyBlock({ type: 'goal', settings: { target: '', current: '' } }), true);
    assert.equal(isEmptyBlock({ type: 'goal', settings: { target: '50' } }), false);
    assert.equal(isEmptyBlock({ type: 'divider' }), false);
});
