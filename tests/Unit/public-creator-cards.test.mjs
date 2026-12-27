import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const script = readFileSync(new URL('../../public/js/public-creator-cards.js', import.meta.url), 'utf8');
const iconScript = readFileSync(new URL('../../public/js/site-identity-theme-icon.js', import.meta.url), 'utf8');

function fixture({ intersection = true, animationFrame = true, reduced = false, dimensions = [[100, 240], [100, 50], [0, 300]] } = {}) {
  const frames = [], timers = [], operations = [];
  let sizeObserver, proximityObserver, changeMotion;
  const media = { matches: reduced, addEventListener(name, fn) { assert.equal(name, 'change'); changeMotion = fn; } };
  const groups = dimensions.map(([available, width], index) => {
    const attributes = new Set(), events = {};
    let copies = 0, scrolls = 0, measurements = 0, duration;
    const data = { available, width };
    const row = {
      getBoundingClientRect() {
        operations.push('read'); measurements++; return { width: data.width };
      },
      cloneNode(deep) {
        assert.equal(deep, true);
        operations.push('write');
        const attrs = {};
        return { attrs, inert: false, setAttribute(key, value) { attrs[key] = value; }, querySelectorAll: () => [{ remove() {} }] };
      },
    };
    const rail = { addEventListener(name, fn) { events[name] = fn; }, contains: () => false, scrollLeft: 5 };
    const track = {
      firstElementChild: row,
      append(copy) {
        assert.equal(copy.attrs['aria-hidden'], 'true');
        assert.ok(Object.hasOwn(copy.attrs, 'data-creator-badge-copy'));
        assert.equal(copy.inert, true);
        operations.push('write'); copies++;
      },
      style: { setProperty(key, value) { assert.equal(key, '--badge-duration'); operations.push('write'); duration = value; } },
    };
    const group = {
      get clientWidth() { operations.push('read'); return data.available; },
      querySelector: selector => selector === '.public-creator-badge-rail' ? rail : track,
      hasAttribute: name => attributes.has(name),
      setAttribute: name => attributes.add(name),
      toggleAttribute(name, value) { operations.push('write'); if (value) attributes.add(name); else attributes.delete(name); },
    };
    return { index, data, group, row, rail, attributes, events, copies: () => copies, measurements: () => measurements,
      duration: () => duration, scrolls: () => scrolls,
      focus: () => events.focusin({ target: { scrollIntoView() { scrolls++; } } }),
    };
  });
  class Resize {
    constructor(fn) { this.fn = fn; this.targets = new Set(); sizeObserver = this; }
    observe(target) { this.targets.add(target); }
    emit(targets) { this.fn(targets.map(target => ({ target }))); }
  }
  class Proximity {
    constructor(fn, options) { assert.equal(options.rootMargin, '400px 0px'); this.fn = fn; this.targets = new Set(); proximityObserver = this; }
    observe(target) { this.targets.add(target); }
    unobserve(target) { this.targets.delete(target); }
    emit(entries) { this.fn(entries.map(([g, isIntersecting]) => ({ target: g.group, isIntersecting }))); }
  }
  vm.runInNewContext(script, {
    document: { querySelectorAll: selector => selector === '[data-creator-badges]' ? groups.map(x => x.group) : [] },
    window: {
      matchMedia: () => media, ResizeObserver: Resize,
      ...(intersection ? { IntersectionObserver: Proximity } : {}),
      ...(animationFrame ? { requestAnimationFrame: fn => frames.push(fn) } : {}),
      setTimeout(fn, delay) { assert.equal(delay, 250); timers.push(fn); },
    },
    getComputedStyle: () => ({ paddingInlineEnd: '0px' }),
  });
  return { groups, operations, frames, timers, sizeObserver, proximityObserver,
    frame: () => frames.shift()?.(),
    near: (...targets) => proximityObserver.emit(targets.map(g => [g, true])),
    motion: value => { media.matches = value; changeMotion(); },
  };
}

test('startup prepares geometry without reading or cloning far-offscreen cards', () => {
  const f = fixture();
  assert.ok(f.groups.every(g => g.attributes.has('data-ready')));
  assert.equal(f.proximityObserver.targets.size, 3);
  assert.equal(f.sizeObserver.targets.size, 0);
  assert.deepEqual(f.operations, []);
  assert.equal(f.groups.reduce((count, g) => count + g.copies(), 0), 0);
  f.proximityObserver.emit([[f.groups[0], false]]);
  assert.equal(f.frames.length, 0);
});

test('nearby groups share one batch of reads, and only overflowing visible rows are cloned', () => {
  const f = fixture();
  const [long, short, hidden] = f.groups;
  f.near(long, short, hidden);
  assert.equal(f.frames.length, 1);
  f.frame();
  assert.equal(long.copies(), 1);
  assert.ok(long.attributes.has('data-overflowing'));
  assert.equal(long.duration(), '12s');
  assert.equal(short.copies(), 0);
  assert.equal(hidden.copies(), 0);
  assert.equal(hidden.measurements(), 0);
  assert.equal(f.sizeObserver.targets.size, 6);
  const firstWrite = f.operations.indexOf('write');
  assert.ok(firstWrite > 0);
  assert.ok(!f.operations.slice(firstWrite).includes('read'));
});

test('a row that fits can become overflowing on resize, with one inert copy only', () => {
  const f = fixture();
  const short = f.groups[1];
  f.near(short); f.frame();
  assert.equal(short.copies(), 0);
  short.data.available = 30;
  f.sizeObserver.emit([short.group, short.row]);
  assert.equal(f.frames.length, 1);
  f.frame();
  assert.equal(short.copies(), 1);
  assert.ok(short.attributes.has('data-overflowing'));
  short.data.available = 100;
  f.sizeObserver.emit([short.group]); f.frame();
  assert.ok(!short.attributes.has('data-overflowing'));
  short.data.available = 30;
  f.sizeObserver.emit([short.group]); f.frame();
  assert.equal(short.copies(), 1);
  assert.ok(short.attributes.has('data-overflowing'));
});

test('keyboard focus or pointer entry activates a card before proximity callback', () => {
  const f = fixture();
  const long = f.groups[0];
  long.focus();
  assert.equal(long.copies(), 1);
  assert.equal(long.scrolls(), 1);
  assert.ok(long.attributes.has('data-overflowing'));
  assert.ok(!f.proximityObserver.targets.has(long.group));
  long.events.pointerenter();
  f.near(long);
  assert.equal(long.copies(), 1);
  long.events.focusout({ relatedTarget: null });
  assert.equal(long.rail.scrollLeft, 0);
});

test('reduced motion never creates a duplicate until motion is allowed', () => {
  const f = fixture({ reduced: true });
  const long = f.groups[0];
  f.near(long); f.frame();
  assert.equal(long.copies(), 0);
  assert.equal(long.measurements(), 0);
  f.motion(false); f.frame();
  assert.equal(long.copies(), 1);
  f.motion(true); f.frame();
  assert.ok(!long.attributes.has('data-overflowing'));
});

test('fallback initializes after initial paint, once, without IntersectionObserver', () => {
  const f = fixture({ intersection: false });
  assert.equal(f.groups[0].copies(), 0);
  f.frame(); assert.equal(f.groups[0].copies(), 0);
  f.frame(); assert.equal(f.groups[0].copies(), 1);
  f.timers[0](); assert.equal(f.groups[0].copies(), 1);
});

test('bounded fallback initializes if frames are paused; old browsers without frames work', () => {
  const f = fixture({ intersection: false });
  f.timers[0]();
  assert.equal(f.groups[0].copies(), 1);
  f.frame(); f.frame();
  assert.equal(f.groups[0].copies(), 1);
  const old = fixture({ intersection: false, animationFrame: false });
  assert.equal(old.groups[0].copies(), 1);
});

test('one shared document listener closes public location disclosures after pointer or Escape', () => {
  const documentEvents = new Map();
  const locations = [0, 1].map(() => {
    const events = {}, buttonEvents = {};
    const detail = { hidden: true };
    const trigger = { addEventListener: (key, fn) => buttonEvents[key] = fn, setAttribute() {}, matches: () => false };
    const location = { querySelector: s => s === 'button' ? trigger : detail, addEventListener: (key, fn) => events[key] = fn,
      contains: target => target === trigger, matches: () => false };
    return { location, trigger, events, buttonEvents, detail };
  });
  vm.runInNewContext(script, {
    document: { querySelectorAll: selector => selector === '[data-creator-location]' ? locations.map(x => x.location) : [],
      addEventListener(name, fn) {
        assert.ok(!documentEvents.has(name), 'avoid one document handler per card');
        documentEvents.set(name, fn);
      } },
  });
  const [a, b] = locations;
  a.events.pointerenter({ pointerType: 'mouse' });
  assert.equal(a.detail.hidden, false);
  b.buttonEvents.click({ pointerType: 'touch' });
  assert.equal(b.detail.hidden, false);
  documentEvents.get('pointerdown')({ target: b.trigger });
  assert.equal(a.detail.hidden, true);
  assert.equal(b.detail.hidden, false);
  documentEvents.get('keydown')({ key: 'Escape' });
  assert.equal(b.detail.hidden, true);
});

function iconFixture(light, dark, { initial = 'light', loading = false, missing = false } = {}) {
  let callback, observerCount = 0, domReady, reads = 0, href = light;
  const icon = { dataset: { lightHref: light, darkHref: dark }, getAttribute: () => href, setAttribute: (_, value) => href = value };
  const documentElement = { dataset: { theme: initial } };
  vm.runInNewContext(iconScript, {
    document: { readyState: loading ? 'loading' : 'complete', documentElement,
      querySelector() { reads++; return missing ? null : icon; },
      addEventListener(name, fn) { assert.equal(name, 'DOMContentLoaded'); domReady = fn; } },
    MutationObserver: class { constructor(fn) { observerCount++; callback = fn; } observe(target) { assert.equal(target, documentElement); } },
  });
  return { href: () => href, observers: () => observerCount, reads: () => reads, ready: () => domReady(),
    theme: value => { documentElement.dataset.theme = value; callback?.(); } };
}

test('shared favicon requires no observer or repeated lookups; different logos still follow theme', () => {
  const shared = iconFixture('/common.png', '/common.png');
  assert.equal(shared.observers(), 0);
  shared.theme('dark');
  assert.equal(shared.href(), '/common.png');
  const distinct = iconFixture('/light.png', '/dark.png', { initial: 'dark' });
  assert.equal(distinct.href(), '/dark.png');
  assert.equal(distinct.observers(), 1);
  distinct.theme('light'); assert.equal(distinct.href(), '/light.png');
  distinct.theme('dark'); assert.equal(distinct.href(), '/dark.png');
  assert.equal(distinct.reads(), 1);
  const loading = iconFixture('/light.png', '/dark.png', { loading: true });
  assert.equal(loading.reads(), 0);
  loading.theme('dark'); loading.ready();
  assert.equal(loading.href(), '/dark.png');
  assert.equal(iconFixture('', '', { missing: true }).observers(), 0);
});
