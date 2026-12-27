import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { gzipSync } from 'node:zlib';
import { pruneGuestHomeSource } from '../../support/frontend/guest-home-entrypoints.mjs';
import { guestHomeSections } from '../../support/frontend/guest-home-sections.mjs';

const read = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
const hash = text => createHash('sha256').update(text).digest('hex');

test('pruning keeps an entire changed, missing or ambiguous span, including shared additions', () => {
    const reviewed = '/* begin */\n.private { color: red; }\n';
    const span = { name: 'test', start: '/* begin */', end: '/* end */', sha256: hash(reviewed) };
    const full = '/* shared */\n' + reviewed + '/* end */\n.shared { color: blue; }\n';
    assert.equal(pruneGuestHomeSource(full, [span]).source, full.replace(reviewed, ''));
    for (const changed of [
        full.replace('color: red', 'color: green'),
        full.replace('/* end */', ''),
        full + '/* end */',
        full.replace('.private', '.public, .private'),
    ]) {
        const result = pruneGuestHomeSource(changed, [span]);
        assert.equal(result.source, changed);
        assert.deepEqual(result.retained, ['test']);
    }
});

test('only an explicitly reviewed alternate span fingerprint is also removable', () => {
    const reviewed = '/* begin */\n.private { color: red; }\n';
    const alternate = reviewed.replace('color: red', 'color: green');
    const unexpected = alternate.replace('color: green', 'color: purple');
    const span = { name: 'test', start: '/* begin */', end: '/* end */', sha256: hash(reviewed), reviewedAlternateSha256: [hash(alternate)] };
    for (const source of [reviewed, alternate]) {
        assert.equal(pruneGuestHomeSource(source + '/* end */', [span]).source, '/* end */');
    }
    assert.equal(pruneGuestHomeSource(unexpected + '/* end */', [span]).source, unexpected + '/* end */');
});

test('reviewed homepage sources deliver significant savings and preserve shared/public behavior', () => {
    for (const extension of ['css', 'js']) {
        const source = read('resources/' + extension + '/app.' + extension);
        const result = pruneGuestHomeSource(source, guestHomeSections[extension]);
        assert.equal(result.retained.length, 0, 'Review changed blocks before reducing them again');
        assert.equal(result.omitted.length, guestHomeSections[extension].length);
        assert.ok(gzipSync(result.source).length < gzipSync(source).length * (extension === 'css' ? 0.9 : 0.6));
        if (extension === 'css') {
            for (const marker of ['@import \'tailwindcss\'', '.site-header', '.marketplace-home-hero', '.marketplace-directory-icon{display:grid', '.marketplace-directory-icon svg{width:19px;height:19px}', '.creator-badge-row--badge', '.profile-dropdown']) {
                assert.ok(result.source.includes(marker), marker + ' must stay');
            }
            for (const marker of ['.workspace-shell{display:grid', '.badge-manager-catalog-grid{display:grid']) {
                assert.ok(!result.source.includes(marker), marker + ' must be absent');
            }
        } else {
            for (const marker of ['initConfiguredPlayers', 'data-theme-toggle', 'data-public-category-menu', 'data-public-mobile-search', 'initializeGlobalFeedback', 'data-blog-video-poster', 'data-profile-avatar-image']) {
                assert.ok(result.source.includes(marker), marker + ' must stay');
            }
            for (const marker of ['initializeBuilderStudio', 'initializeWorkspaces', 'data-post-featured-dropzone']) {
                assert.ok(!result.source.includes(marker), marker + ' must be absent');
            }
        }
    }
});
