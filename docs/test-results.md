# Executed verification

## 1.0.6 — linking eligibility and undo

The 2026-12-12 review of the first page of Kreativ Font suggestions showed high-scoring examples blocked by ambiguous or complex HTML. These remain manual-review cases. An existing matching phrase is no longer required when the source passes supported-content checks. A complete refresh is needed to regenerate older cached suggestions.

The functional matrix passed on MySQL 8.4.13, PHP 7.4.33/8.5.3, and WordPress 6.2/7.2. The browser suite passed 30 accessibility audits and 96 checks. Those runs used package SHA-256 `46ccd460895233d184489e419cb35f56e486a1ad45a8886c4e160ec83c46d531`; the final package differs only in its `Tested up to` readme header and has SHA-256 `b4755998d950a54fa68089cfbd64835f4e5ba0caa064deac927fc36b1f1c3d7c`. The final package passed the WordPress 7.2/PHP 8.5.3 matrix and default and experimental Plugin Check. Results are in `docs/results/1.0.6-review/`.

Bulk insertion remains deferred: the relevance score is not a guarantee of editorial suitability, and the reviewed high-scoring examples include complex markup requiring human review.

Recorded on 2026-10-30. All WordPress sites used disposable fixture content outside the repository. No production WordPress content was modified.

## Final security, accessibility, and directory-readiness review — 1.0.1

The [final review](final-review.md) records the fixes and verification for version **1.0.1**. The delivered ZIP passed all four PHP 7.4.33/8.5.3 × WordPress 6.2/7.1.4 combinations on native MySQL 8.4.13: **708 checks and 40 concurrent-start pairs**, with no failures. Each combination passed 86 integration, 37 security, 13 transaction-fault, 11 crash-recovery, 23 HTTP, and 7 multisite checks, plus 10 race pairs.

Both default and experimental Plugin Check 2.1.0 suites passed on current WordPress under both PHP runtimes. The browser review passed 92 checks, including 29 accessibility audits, with no automated WCAG A/AA violations in the tested plugin UI. See the report for incomplete/manual-review candidates and untested assistive-technology/browser coverage. WPCS, PHPCompatibilityWP, PHP 7.4/JavaScript syntax, Composer audit, npm audit, upgrade preservation, and package/source consistency checks also passed.

Latest ZIP SHA-256: `646da5a635c78c2494a579357802e24d1505ec00e2888cf546fc86b7456e2b5a`. Raw output is in [final-review/](results/final-review/); the [native summary](results/final-review/native-packaged/summary.json) records the same checksum. Earlier performance measurements and version 1.0.0 records below are preserved as historical evidence.

## Earlier native MySQL and PHP 7.4 verification — 1.0.0

The final release ZIP was installed and tested against **MySQL 8.4.13**, using a generated `caching_sha2_password` account with privileges limited to the fixture databases. MySQL used a private Unix socket; no existing database service or production content was used.

| WordPress | PHP runtime | Integration | SQL failure/storage checks | SIGKILL recovery | HTTP checks | Multisite | Concurrent-start pairs |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 6.2 | 7.4.33 | 86 passed | 13 passed | 11 passed | 18 passed | 7 passed | 10 passed |
| 7.1.4 | 7.4.33 | 86 passed | 13 passed | 11 passed | 18 passed | 7 passed | 10 passed |
| 6.2 | 8.5.3 | 86 passed | 13 passed | 11 passed | 18 passed | 7 passed | 10 passed |
| 7.1.4 | 8.5.3 | 86 passed | 13 passed | 11 passed | 18 passed | 7 passed | 10 passed |

All final matrix commands returned success. This totals 540 functional/database/HTTP/multisite checks and 40 independent two-process race pairs. Plugin Check 2.1.0 also returned “Checks complete. No errors found.” against the installed ZIP on WordPress 7.1.4 under both PHP 7.4 and PHP 8.5. WPCS and PHPCompatibilityWP were rerun with no findings.

The native failure tests exposed unchecked transaction start, row-lock, and commit results. The final code checks those results before continuing, aborts failed insertions/undo, and attempts rollback. Index replacement also checks BEGIN and COMMIT, retaining the previous graph on failure. Failure injection confirms content/history/index preservation; MyISAM posts or history tables disable automatic editing. Selected pre-fix reproduction output is retained separately from the passing final logs.

The crash suite terminates separate PHP processes with SIGKILL after their post update but before commit, for both insertion and undo. Fresh connections verify rollback, an abandoned lease prevents premature retries, lease expiry permits recovery, and exactly one link is inserted. It also kills a scan after graph commit but before its checkpoint, then verifies safe replay and completion.

Saved final output: [native-packaged/summary.json](results/native-packaged/summary.json), [native source/load results](results/native/), and the per-suite logs in [native-packaged/](results/native-packaged/). PHP 8.5 logs contain deprecations from the WP-CLI dependency and, on WordPress 6.2, old core code; these are recorded rather than attributed to this plugin. Injected missing-table errors in the database-fault tests are intentional. The PHP 7.4 functional runs do not show plugin runtime warnings.

## Native load measurements

| Run | Posts | Scan time | Batches | Slowest batch | Peak PHP CLI memory | Orphan report |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Initial native fixture scan | 10,000 | 179.523 s | 804 | 60.324 s | 52.50 MiB | 0.064 s |
| Instrumented native refresh | 10,000 | 108.280 s | 803 | 0.478 s | 52.50 MiB | 0.063 s |

Both runs used WordPress 7.1.4, actual PHP 7.4.33, MySQL 8.4.13, and a batch size of 25. Both found the expected **9,000 links and 1,000 orphaned posts**. Fixture generation took 130.17 seconds before the initial scan; that setup time is excluded from the scan timing.

The initial native run included a single 60-second wall-clock batch outlier while other test processes were active. Its cause was not established. An instrumented repeat did not reproduce it: no inter-query gaps exceeded one second and no batch exceeded two seconds. The saved profile includes both the batch and query-gap diagnostics. These are local CLI measurements, not worst-case hosting or PHP-FPM guarantees.

Raw native measurements: [initial run](results/native/benchmark-10000-native-initial.json), [instrumented refresh](results/native/benchmark-10000-native-profiled.json), and [graph assertions](results/native/benchmark-graph-counts.json).

## Earlier SQLite verification

The checks and measurements below were collected before the native follow-up. The updated transaction checks were also regression-tested on both SQLite WordPress fixtures, with 86 checks passing on each.

## Functional and security checks

| Check | Environment | Actual result |
| --- | --- | --- |
| Integration suite | WordPress 6.2, PHP 8.5.3, official SQLite integration 3.1.2 | 86 passed, 0 failed |
| Integration suite | WordPress 7.1.4, PHP 8.5.3, official SQLite integration 3.1.2 | 86 passed, 0 failed |
| Packaged ZIP integration | WordPress 7.1.4, PHP 8.5.3 | 86 passed, 0 failed |
| Independent process races | WordPress 6.2, two separate PHP processes, ten barrier-synchronized attempts | Exactly one start accepted per pair; all 10 pairs passed |
| Packaged ZIP process races | WordPress 7.1.4 multisite | All 10 pairs passed; exactly one scan per pair |
| HTTP endpoint checks | WordPress 7.1.4, actual loopback HTTP server | 18 passed; reports, all five CSV exports, administrator nonce enforcement, and anonymous/subscriber denial |
| Multisite isolation and cleanup | WordPress 7.1.4, network activation, multiple fixture sites | 7 passed |
| WordPress Plugin Check 2.1.0 | Clean installed release ZIP, default checks; no CLI error/warning exclusions | “Checks complete. No errors found.” |
| WordPress coding standards | WPCS 3.3, runtime PHP source, including scope indentation | 0 errors, 0 warnings |
| PHP compatibility | PHPCompatibilityWP, target PHP 7.4+ | Exit 0, no findings; static analysis only |
| PHP and JavaScript syntax | PHP 8.5.3 CLI, Node syntax check | Passed |

The real two-process regression test exposed a race in using WordPress `add_option()` as a mutex. The final lease uses `INSERT IGNORE` against the unique option-name index, followed by compare-and-swap only for expired owners. Scan state caches are invalidated after lease acquisition. The concurrency runner is retained to prevent regression.

Expected direct-query/static-analysis annotations remain in source for dedicated tables, prepared SQL fragments, trusted identifiers, native DOM names, read-only filters, and HTTP output streaming. Plugin Check was run against the ZIP without suppressing findings through CLI flags. A clean result is not a guarantee of WordPress.org approval.

## Browser checks

Executed in a real browser against the fixture WordPress admin:

* Login, dashboard rendering, all eight linked metric cards, and scan status.
* Suggestions → precise before/after dialog → explicit insertion confirmation.
* History undo confirmation and return to the dashboard.
* Gutenberg `wp.blocks.parse()` accepted a paragraph containing the generated operation marker with `isValid: true` and no validation issues; serialization retained that marker.
* At a 390 px viewport the dashboard body width was 390 px and all eight cards remained available.

These checks are a smoke test, not a full accessibility or browser compatibility audit.

## Load measurements

The representative dataset uses 20 design topics, stored Gutenberg paragraphs, real local links, and contextual matching phrases. An otherwise empty 10,000-post fixture site produces 9,000 non-self links and 1,000 orphans. Batch size was 25. No all-post pairwise comparison is performed.

| Measurement | Posts | Scan time | Batches | Slowest batch | Peak CLI process memory | Orphan report |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Initial scale test | 1,010 (1,000 generated + 10 functional fixtures) | 30.567 s | 85 | 1.036 s | 63.31 MiB | 0.016 s |
| Full-size fixture test | 10,000 | 308.878 s | 803 | 1.256 s | 61.31 MiB | 0.154 s |
| Final lease regression refresh | 10,000 | 305.997 s | 803 | 1.310 s | 61.31 MiB | 0.154 s |

The first two measurements were collected during development; the final refresh reruns the complete scan after the atomic-lease correction. The runner flushes WordPress runtime object caches between batches, but uses one CLI process. Peak process memory includes fixture/setup work where applicable. These measurements use the official SQLite MySQL-translation driver on this workstation, not a native MySQL service, PHP-FPM, or shared hosting. Fixture articles are short; long articles and third-party plugins need separate measurements.

## Not executed

* Other native MySQL versions, MariaDB, database-server power-loss/failover, and every transport-reconnection timing. Native MySQL 8.4, InnoDB/MyISAM guards, and selected PHP-worker crash recovery are now covered above.
* A formal WCAG 2.2 AA audit, screen-reader review, Classic Editor plugin UI, and cross-browser matrix.
* A broad page-builder/SEO-plugin interoperability matrix or domain-expert review of suggestions across multiple languages.
* Every possible process-termination timing during saves or scans. The native SIGKILL tests cover specific save/undo/checkpoint boundaries; exhaustive fault injection was not performed.

The requested native MySQL/PHP runtime compatibility checks are complete. Use the reproducible commands in [TESTING.md](../TESTING.md) to verify other hosting versions and representative site-specific plugins/content.

## Saved outputs

Raw executed output and machine-readable measurements are in [results/](results/). The earlier version 1.0.0 ZIP SHA-256 was `b38ed89cd264bbc384ef0e6f4ce87160bb61ec7237c2d3c826cc5de709f93b91`; the latest package is identified above.

The temporary native MySQL/HTTP processes used for this verification were stopped, and their disposable fixture directories were removed after saving the records. The default linked PHP runtime was not switched.
## Published 1.0.5 installation and upgrade — 2026-12-12

The WordPress.org download (`29e4da2e869bf32a1e2240de2b45a696b45b54c8474a187ff77403cacbb48388` SHA-256) passed the disposable native MySQL 8.4.13 matrix on PHP 7.4.33 and 8.5.3 with WordPress 6.2 and 7.2. All integration, security, concurrency, transaction, crash-recovery, HTTP, and multisite checks passed. The published package differs from the original reviewed ZIP only in `readme.txt`, updated for the directory listing.

A separate disposable WordPress 7.2/PHP 8.5.3 test installed version 1.0.4, set a non-default batch size, and upgraded to the published 1.0.5 ZIP. The updated plugin remained active and retained that setting. This covers one upgrade path and setting, not every possible site configuration.
