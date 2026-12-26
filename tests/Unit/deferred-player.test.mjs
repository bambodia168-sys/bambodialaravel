import assert from 'node:assert/strict';
import { mkdtemp, copyFile, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { test } from 'node:test';

const settle = async () => {
    // Wait for the actual dynamic module import, without loading a browser.
    for (let i = 0; i < 40 && !globalThis.playerMounts; i++) {
        await new Promise(resolve => setTimeout(resolve, 5));
    }
};

test('Plyr enhancement stays deferred for offscreen inline videos and mounts once when needed', async () => {
    const directory = await mkdtemp(join(tmpdir(), 'bambodia-deferred-player-'));
    try {
        await writeFile(join(directory, 'package.json'), '{"type":"module"}');
        await copyFile(new URL('../../resources/js/video-player.js', import.meta.url), join(directory, 'video-player.js'));
        await writeFile(join(directory, 'plyr-player.js'), 'export function enhancePlyr() { globalThis.playerMounts++; }');
        const observers = [];
        class Observer {
            constructor(callback, options) { this.callback = callback; this.options = options; observers.push(this); }
            observe(element) { this.element = element; }
            disconnect() { this.disconnected = true; }
        }
        function shellFixture() {
            const video = new EventTarget();
            video.paused = true;
            const retry = new EventTarget();
            const shell = new EventTarget();
            shell.dataset = { configuredPlayer: 'plyr' };
            shell.closest = () => null;
            shell.querySelector = selector => ({video, '[data-player-recovery]': {}, '[data-player-retry]': retry}[selector] ?? null);
            return { shell, video };
        }
        globalThis.IntersectionObserver = Observer;
        globalThis.window = {IntersectionObserver: Observer};
        globalThis.playerMounts = 0;
        const { initConfiguredPlayers } = await import(pathToFileURL(join(directory, 'video-player.js')));
        const first = shellFixture();
        globalThis.document = { querySelectorAll: selector => selector === '[data-configured-player]' ? [first.shell] : [] };
        initConfiguredPlayers();
        assert.equal(observers.length, 1);
        assert.equal(observers[0].options.rootMargin, '200px');
        observers[0].callback([{isIntersecting:false}]);
        assert.equal(globalThis.playerMounts, 0);
        observers[0].callback([{isIntersecting:true}]);
        await settle();
        assert.equal(globalThis.playerMounts, 1);
        assert.equal(observers[0].disconnected, true);
        first.shell.dispatchEvent(new Event('pointerdown'));
        await new Promise(resolve => setTimeout(resolve, 20));
        assert.equal(globalThis.playerMounts, 1);
        const second = shellFixture();
        globalThis.document = { querySelectorAll: selector => selector === '[data-configured-player]' ? [second.shell] : [] };
        initConfiguredPlayers();
        assert.equal(observers.length, 2);
        second.shell.dispatchEvent(new Event('focusin'));
        for (let i=0; i<40 && globalThis.playerMounts<2; i++) await new Promise(resolve => setTimeout(resolve, 5));
        assert.equal(globalThis.playerMounts, 2);
        assert.equal(observers[1].disconnected, true);
    } finally {
        for (const name of ['IntersectionObserver', 'window', 'document', 'playerMounts']) delete globalThis[name];
        await rm(directory, {recursive:true,force:true});
    }
});
