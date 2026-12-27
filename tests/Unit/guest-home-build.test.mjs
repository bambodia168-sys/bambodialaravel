import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { gzipSync } from 'node:zlib';

const directory = new URL('../../public/build/', import.meta.url);
const manifest = JSON.parse(readFileSync(new URL('manifest.json', directory), 'utf8'));
const gzipBytes = file => gzipSync(readFileSync(new URL(file, directory))).length;

// Include synchronously imported chunks and their CSS, not lazy video paths.
// Count each file once, as the browser requests each hashed asset only once.
function initialAssets(keys) {
    const visited = new Set();
    const files = new Set();
    const visit = key => {
        if (visited.has(key)) return;
        visited.add(key);
        const item = manifest[key];
        assert.ok(item, 'Missing manifest entry ' + key);
        if (item.file) files.add(item.file);
        for (const css of item.css ?? []) files.add(css);
        for (const child of item.imports ?? []) visit(child);
    };
    keys.forEach(visit);
    return { files, bytes: [...files].reduce((sum, file) => sum + gzipBytes(file), 0) };
}

test('production guest homepage manifest builds and reduces initially loaded application assets', () => {
    const full = initialAssets(['resources/css/app.css', 'resources/js/app.js']);
    const lean = initialAssets(['resources/css/guest-home.css', 'resources/js/guest-home.js']);
    assert.ok(!lean.files.has(manifest['resources/css/app.css'].file));
    assert.ok(!lean.files.has(manifest['resources/js/app.js'].file));
    assert.ok(lean.bytes < full.bytes * 0.9, 'Expected at least 10% gzip savings: ' + JSON.stringify({ before: full.bytes, after: lean.bytes }));
    console.log('Initial application CSS/JS gzip bytes:', full.bytes, '→', lean.bytes);
});
