# Performance evidence · 17 December 2026

The historical 1,274 ms average and 6,059 ms worst case include multiple request types. They cannot be compared directly with the following Windows PHP 8.4.12 CLI, MySQL 8.0.46, WordPress 7.1.4 measurements. No Redis, Cloudflare, TLS, PHP-FPM or production traffic was involved.

## Isolated wp_authenticate

Twenty calls per row, object cache flushed per call, same synthetic identity set, core hashing and Olama Users. Baseline used the original Users code. Live used the Users companion and Olama Login with profiling and a raised account threshold of 100 to measure repeated invalid hashes. Samples were sequential. The same PHP process served a series, excluding startup, cookie delivery, shutdown writes and redirects. Values below are milliseconds. SQL counts are means inside the measured call. With 20 observations nearest-rank p99 equals the maximum.

| Case | Original mean / p50 / p95 / max | Live mean / p50 / p95 / max | Queries before → after | Checks before → after |
|---|---|---|---|---|
| Family | 535 / 523 / 618 / 680 | 243 / 237 / 276 / 286 | 6.05 → 7.10 | 2 → 1 |
| Employee | 255 / 254 / 274 / 285 | 240 / 229 / 277 / 288 | 2 → 5 | 1 → 1 |
| Temporary exact | 264 / 259 / 315 / 315 | 240 / 241 / 267 / 267 | 2 → 5 | 1 → 1 |
| Temporary alias | 281 / 271 / 322 / 338 | 247 / 243 / 258 / 296 | 9 → 10 | 1 → 1 |
| Administrator password only | 256 / 255 / 280 / 280 | 233 / 231 / 250 / 251 | 2 → 5 | 1 → 1 |
| Bad family password | 549 / 538 / 635 / 648 | 256 / 256 / 270 / 303 | 8 → 9 | 2 → 1 |
| International phone | 535 / 527 / 584 / 667 | 241 / 240 / 253 / 256 | 8 → 7 | 2 → 1 |

Numeric family mean fell about 55%. Other differences include machine noise. Overall SQL reduction was not achieved. Source counters and independent account checks add reads. Raw [baseline](../tests/baseline.txt) and [live](../tests/live.txt) rows contain case, mean, p50, p95, p99, max, mean queries, max check count and process peak bytes. These are development snapshots, not release guarantees. Subsequent policy and display changes received regression checks rather than a second full timing series.

## Cold process and HTTP

Fresh PHP processes used wp_signon and synthetic ordinary users. [Burst data](../tests/burst.txt) lists mean, p50, p95, p99 and max. Request time starts at PHP startup and ends after sign-on before shutdown. Each process peaked at 34 MiB and sign-on used ten queries. Three groups of six independent users were launched per parallel mode.

| Mode | n | Sign-on mean / p95 | Request mean / p50 / p95 / max |
|---|---:|---|---|
| Serial, timing off | 10 | 261 / 288 | 634 / 622 / 669 / 669 |
| Serial, timing on | 10 | 260 / 284 | 623 / 620 / 658 / 658 |
| Six workers | 18 | 407 / 448 | 1156 / 1093 / 1319 / 1319 |
| Six, exam flag | 18 | 399 / 432 | 1134 / 1118 / 1205 / 1205 |

Profiling overhead was indistinguishable from noise in this small serial sample. Mean CPU from first observation to shutdown was 328 ms over 28 timed ordinary successes and 360 ms over 18 exam-flag successes. This test did not run an actual exam. The broader request p95 exceeded 1,200 ms under concurrency. Repeat with production-equivalent hardware, server queueing and representative school arrivals.

Eight uncached HTTP GETs per configuration averaged 357 ms with the patched Users plugin alone, 368 ms in live mode and 510 ms with the wider test stack. These are document response times without browser assets. A wider-stack Two-Factor backup-code flow with Simple History measured 1,047 ms for the challenge and 873 ms for success server-side. Browser steps including rendering/navigation took 2,157 and 3,146 ms. A failed MFA request measured 2,336 ms server-side. Small samples and provider work prevent any peak guarantee.

## Boundaries

Request elapsed time ends at WP shutdown. Initialization ends at login_init. Credential time includes the native verifier, its hooks and possible rehash. Account measures the late check. Session measures the interval from successful filter result to early wp_login. MFA measures validation request work through provider completion or failure. Redirect ends at the redirect filter. Audit covers the direct Users write where present. HTTP reports observed completions and last measured interval. CPU starts at the first marker. Monitor measures payload assembly only. Stages overlap and must not be summed. SQL time requires existing SAVEQUERIES data. Overlap is reconstructed from request start and duration on the selected event page. In-flight work and missing rows are invisible. Multiple sign-ons in one PHP request produce one terminal observation. PHP time cannot establish the cause of host saturation.
