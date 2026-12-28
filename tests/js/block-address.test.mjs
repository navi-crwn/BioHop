import test from 'node:test';
import assert from 'node:assert/strict';
import { isDeadButton } from '../../resources/js/block-address.js';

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
