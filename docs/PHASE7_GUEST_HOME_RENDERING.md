# Phase 7 — guest homepage rendering assets

Phase 6 SpeedVitals mobile (South Carolina) measured 76%, LCP 3.4 s,
TTFB 1.7 s, TBT 318 ms and approximately 191 KB of unused stylesheet text.
GTmetrix measured 89%. These are individual lab runs; they are not a guarantee
of field performance.

## Targeted change

Vite builds a second, guest-home-only CSS and JS entry. The normal app source,
entrypoints, CSS order, public header, home cards, cart, cookie notices,
localization, player enhancements, error feedback and security controls are
retained. Only the reviewed exact source spans used by private workspaces,
Builder Studio, private licensing and administration are dropped. Unrelated
pages and signed-in home visitors continue using the full app. Vite development
uses the complete assets through the fallback imports.

The source-level measurements on the Phase 6 commit:
- CSS: 297,700 → 237,686 bytes (20.2% reduction), gzip 54,217 → 44,388.
- JS: 84,493 → 31,039 bytes (63.3% reduction), gzip 20,542 → 8,440.
- This is source text, not the minified production transfer or a measured
  Lighthouse score. CI separately compares the complete initial manifest
  dependency graphs and requires at least 10% gzip reduction.

## Review and safeguards

The review list specifies the first and following source anchors and a SHA-256
of the complete span. If either anchor changes, is repeated, is out of order,
or the contents change, the full block is retained. No regex-based blind
purging or runtime detection of authenticated content is used. A reviewer
should re-check selectors/listeners and guest-home markup before updating
the hash; the test makes a change visible rather than silently omitting new
shared code. Existing application CSS and JS files are otherwise untouched.

Do not change Cloudflare WAF, bot management, security JS, cache rules,
cookies, sessions, guest-cart policies or protected media access. Do not
apply blanket public HTML caching. TTFB remains a separate origin latency
investigation; avoid claiming improved TTFB from this frontend change.

## Deployment gate

Use a successful CI run and its Phase 7 Vite artifact. Compare the exact
production application sources, partials and manifest with the tested
revision before overlaying assets. Preserve any independently deployed
changes; if there is divergence, reconcile and repeat build and tests first.
Stage both guest entries and every synchronous/dynamic dependency before
switching the homepage layout; preserve normal manifest entries and back up
the originals. Never replace a live manifest with one that does not match
the installed files. Ensure guest/localized home, signed-in home, creators,
search, login, cart and published content work, test both themes and
responsive devices, and verify private/no-store responses remain unchanged.
Run matched-location GTmetrix and SpeedVitals after deployment, preferably
multiple samples to distinguish improvements from origin variability.


## Production reconciliation (Phase 7 deployment gate)

The live app.css contained three directory icon styling rules missing from the
Phase 6 repository snapshot. These are backported byte-for-byte; the resulting
source Git blob matches production (5a6547a907fdb46f7cb722293807c0294b617b77).

The independently deployed app.js has Builder Studio terms and gallery changes
only inside the reviewed builder-and-license-editor span. The complete span was
reviewed, and pruning audited spans produces byte-identical guest JavaScript
from both revisions. Its exact alternate SHA-256 is explicitly allowlisted; no
unknown SHA is pruned. The previously deployed complete JS remains untouched,
including private builder and workspace functionality. Video/player dependencies
and package.json matched the original repository files byte-for-byte.

Deployment installs the guest entries and their transitive hashed assets only;
existing manifest entries, assets, footer customizations and Blade changes must
remain intact. The only live layout edit is the guarded homepage @vite selection.
