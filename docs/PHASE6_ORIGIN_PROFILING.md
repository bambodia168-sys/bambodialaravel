# Phase 6: Origin and database profiling

## Findings (production, 2026-12-26)

- Five sequential requests from the server measured median local origin TTFB about 278 ms and public TTFB about 474 ms; the previous remote mobile test measured a much higher 2.8 s. Do not assume one remote test represents steady-state origin response.
- A read-only Laravel guest-home diagnostic (array session driver for only the diagnostic process) returned HTTP 200; after HTTP-kernel bootstrap it recorded 54 SQL queries totaling 56.2 ms. Ten queries were repeated job-category catalog reads: five historical and five active top-level queries.
- Ten category reads are replaced with one ordered catalog read, memoized only for a GET/HEAD request. Existing active/historical/legacy label precedence and fresh submission validation remain intact.
- MySQL EXPLAIN showed a listing index lookup and small table scans (estimated 8 users / 59 categories), not evidence for new production indexes.
- PHP-FPM OPcache is enabled. The sampled server showed allocated swap but no ongoing swap activity or memory pressure; no global PHP-FPM or OS tuning is justified by this snapshot.
- An isolated route-cache compilation (temporary APP_ROUTES_CACHE) exceeded the default 128 MiB CLI limit. Retried with a per-process 384 MiB ceiling: output was ~12 MB, matched the same 8,384 routes and sampled middleware, but increased uncached CLI peak 54.5 MiB to 107.6 MiB and did not improve one CLI boot/request sample. This is not an FPM benchmark. Leave route caching alone pending a dedicated, representative test.
- Do not enable broad config caching: the app's service provider dynamically configures the R2 disk from an encrypted database record. Avoid freezing or serializing that runtime configuration.
- No migration, persistent category cache, authorization change, content review changes, media changes, session change, Cloudflare setting change or server-wide configuration change is required.

## Verification

Run the complete repository CI; the focused feature tests verify parity of active, inactive, nested and legacy labels, request boundary and mutation behavior, and a five-job homepage's one catalog read with private cache control and draft exclusion. On production compare fixed-route HTTP statuses and response cache directives. Re-run the anonymized query-count diagnostic and same-region benchmarks. Single lab reports can vary; report all results, including regressions.
