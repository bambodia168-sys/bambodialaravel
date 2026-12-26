import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const script = readFileSync(new URL('../../public/js/public-creator-cards.js', import.meta.url), 'utf8');

function fixture(hasObserver) {
    let initialized = 0;
    let callback;
    let observed;
    let unobserved;
    const attributes = new Set();
    const row = { cloneNode: () => ({ setAttribute() {}, querySelectorAll: () => [] }) };
    const rail = { addEventListener() {} };
    const track = { firstElementChild: row, append() { initialized++; } };
    const badges = {
        querySelector: selector => selector === '.public-creator-badge-rail' ? rail : track,
        hasAttribute: name => attributes.has(name),
        setAttribute: name => attributes.add(name),
    };
    const intersection = class {
        constructor(fn, options) { callback = fn; assert.equal(options.rootMargin, '300px 0px'); }
        observe(target) { observed = target; }
        unobserve(target) { unobserved = target; }
    };
    const context = {
        document: { querySelectorAll: selector => selector === '[data-creator-badges]' ? [badges] : [] },
        window: {
            matchMedia: () => ({ addEventListener() {} }),
            ...(hasObserver ? { IntersectionObserver: intersection } : {}),
        },
        IntersectionObserver: hasObserver ? intersection : undefined,
        ResizeObserver: class { observe() {} },
    };
    vm.runInNewContext(script, context);
    return {
        badges, attributes, initialized: () => initialized,
        observed: () => observed, unobserved: () => unobserved,
        enter: (isIntersecting) => callback([{ target: badges, isIntersecting }], { unobserve: target => { unobserved = target; } }),
    };
}

test('below-fold badges stay static until close to viewport; initialize only once', () => {
    const f = fixture(true);
    assert.equal(f.observed(), f.badges);
    assert.equal(f.initialized(), 0);
    f.enter(false);
    assert.equal(f.initialized(), 0);
    f.enter(true);
    assert.equal(f.unobserved(), f.badges);
    assert.equal(f.initialized(), 1);
    assert.ok(f.attributes.has('data-ready'));
    f.enter(true);
    assert.equal(f.initialized(), 1);
});

test('browsers without intersection observer initialize normally', () => {
    const f = fixture(false);
    assert.equal(f.initialized(), 1);
    assert.ok(f.attributes.has('data-ready'));
});
