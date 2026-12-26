import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const script = readFileSync(new URL('../../public/js/public-creator-cards.js', import.meta.url), 'utf8');

function fixture(hasAnimationFrame) {
    let initialized = 0;
    let fallback;
    const frames = [];
    const attributes = new Set();
    const row = { cloneNode: () => ({ setAttribute() {}, querySelectorAll: () => [] }) };
    const rail = { addEventListener() {} };
    const track = { firstElementChild: row, append() { initialized++; } };
    const badges = {
        querySelector: selector => selector === '.public-creator-badge-rail' ? rail : track,
        hasAttribute: name => attributes.has(name),
        setAttribute: name => attributes.add(name),
    };
    const context = {
        document: { querySelectorAll: selector => selector === '[data-creator-badges]' ? [badges] : [] },
        window: {
            matchMedia: () => ({ addEventListener() {} }),
            setTimeout(fn, delay) { fallback = fn; assert.equal(delay, 250); },
            ...(hasAnimationFrame ? { requestAnimationFrame: fn => frames.push(fn) } : {}),
        },
        ResizeObserver: class { observe() {} },
    };
    vm.runInNewContext(script, context);
    return {
        attributes, initialized: () => initialized,
        frame: () => frames.shift()?.(), fallback: () => fallback?.(),
    };
}

test('prepare all badge carousels after the initial frame, once', () => {
    const f = fixture(true);
    assert.equal(f.initialized(), 0);
    f.frame();
    assert.equal(f.initialized(), 0);
    f.frame();
    assert.equal(f.initialized(), 1);
    assert.ok(f.attributes.has('data-ready'));
    f.fallback();
    assert.equal(f.initialized(), 1);
});

test('bounded fallback initializes badges even if frames are paused', () => {
    const f = fixture(true);
    f.fallback();
    assert.equal(f.initialized(), 1);
    f.frame();
    f.frame();
    assert.equal(f.initialized(), 1);
});

test('browsers without animation frames initialize normally', () => {
    const f = fixture(false);
    assert.equal(f.initialized(), 1);
    assert.ok(f.attributes.has('data-ready'));
});
