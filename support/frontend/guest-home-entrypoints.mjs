import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { guestHomeSections } from './guest-home-sections.mjs';

const digest = value => createHash('sha256').update(value).digest('hex');

// Keep the original order and all shared rules/listeners. Never infer unused
// selectors from a snapshot: dynamic menu, cookie, error, cart and badge states
// must remain styled and interactive. Only omit reviewed, byte-identical spans.
export function pruneGuestHomeSource(source, sections) {
    let output = source;
    const omitted = [];
    const retained = [];
    for (const section of sections) {
        const start = output.indexOf(section.start);
        const end = output.indexOf(section.end);
        if (start < 0 || end <= start ||
            output.indexOf(section.start, start + section.start.length) !== -1 ||
            output.indexOf(section.end, end + section.end.length) !== -1 ||
            ![section.sha256, ...(section.reviewedAlternateSha256 ?? [])].includes(digest(output.slice(start, end)))) {
            retained.push(section.name);
            continue;
        }
        output = output.slice(0, start) + output.slice(end);
        omitted.push(section.name);
    }
    return { source: output, omitted, retained };
}

const entries = Object.entries(guestHomeSections).map(([ext, sections]) => ({
    entry: fileURLToPath(new URL('../../resources/' + ext + '/guest-home.' + ext, import.meta.url)),
    original: fileURLToPath(new URL('../../resources/' + ext + '/app.' + ext, import.meta.url)),
    sections,
}));

export function guestHomeEntrypoints() {
    return {
        name: 'bambodia-guest-home-entrypoints',
        enforce: 'pre',
        apply: 'build',
        load(id) {
            const entry = entries.find(item => item.entry.replace(/\\/g, '/') === id);
            if (!entry) return null;
            this.addWatchFile(entry.original);
            const result = pruneGuestHomeSource(readFileSync(entry.original, 'utf8'), entry.sections);
            if (result.retained.length) {
                this.warn('Guest home kept changed/unrecognized sections: ' + result.retained.join(', '));
            }
            return { code: result.source, map: null };
        },
    };
}
