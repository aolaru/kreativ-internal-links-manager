# Final release review — 1.0.1

Reviewed on 2026-10-30. The identified issues were fixed, and the final installable ZIP passed the checks below. No production site was modified and no WordPress.org submission was made.

Release: [kreativ-internal-link-manager-1.0.1.zip](../dist/kreativ-internal-link-manager-1.0.1.zip), 58,898 bytes, 20 files.

SHA-256: `646da5a635c78c2494a579357802e24d1505ec00e2888cf546fc86b7456e2b5a`.

## Security and content integrity

Reviewed administrative entry points, capability and nonce checks, SQL construction, output escaping, preview ownership, content patches, transactions, installation, exports, and uninstall behavior.

* Prevented automatic patches from splitting HTML character references or accepting overlapping duplicate phrases. Malformed UTF-8 is refused, and preview snippets preserve complete character boundaries.
* Hardened CSV formula protection for malformed input. The native PHP 7.4 test exposed a WordPress UTF-8 cleanup return-value difference; invalid cells now become empty before formula-prefix checks.
* Required POST for authenticated AJAX actions and returned HTTP 400 for invalid export reports.
* Verified required database columns and index names before marking setup complete. Failed setup leaves services unregistered and permits a later retry.
* Corrected history rendering for users who can manage options but cannot edit the source post. Preview and undo controls now reflect source-editing permission.

Regression coverage includes cross-user preview reuse, changed builder/publication state, stale report visibility, denied edits, unchanged source bytes after refusal, CSV prefixes, and failed/recovered schema creation. Existing transactional, concurrency, crash-recovery, and multisite protections also passed again.

## Accessibility

Added meaningful action names and untitled-post labels, row headers, named keyboard-scrollable report regions, checkbox grouping, explicit focus indicators, larger report-link targets, and narrow-screen control/dialog sizing. Dialogs contain keyboard focus and restore the trigger on Escape. Scan controls preserve focus while requests run and hand it to the next visible control. Status updates use WordPress's `wp.a11y` live regions without taking focus during background work.

Insertion, undo, and scan results remain visible with an explicit refresh link. Removed automatic page reloads that could discard feedback and focus.

The final browser run passed **92 checks, including 29 axe accessibility audits**, with no automated WCAG A/AA violations or uncaught JavaScript errors in the tested plugin UI. It covered all seven admin pages at 1280px, 390px, and 320px, plus empty/paginated reports, details, dialogs, errors, keyboard insertion/undo, scan transitions, and background completion. Desktop and 320px screenshots were also visually inspected.

Axe retained manual-review candidates for color contrast and an empty details table. The empty table has column headers and no data rows; populated tables have explicit row/column headers. Sampled inherited text/background pairs exceeded 4.5:1 in the tested admin scheme. These observations are limited to the inspected rendering. Actual VoiceOver/NVDA speech output, other browsers/admin schemes, and a formal WCAG conformance audit were not performed. See [browser results](results/final-review/browser.json) and [contrast samples](results/final-review/contrast-samples.json).

## Executed release verification

All four combinations installed the same ZIP on native MySQL 8.4.13:

| WordPress | PHP | Integration | Security | Transaction faults | Crash recovery | HTTP | Multisite | Race pairs |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 6.2 | 7.4.33 | 86 | 37 | 13 | 11 | 23 | 7 | 10 |
| 7.1.4 | 7.4.33 | 86 | 37 | 13 | 11 | 23 | 7 | 10 |
| 6.2 | 8.5.3 | 86 | 37 | 13 | 11 | 23 | 7 | 10 |
| 7.1.4 | 8.5.3 | 86 | 37 | 13 | 11 | 23 | 7 | 10 |

This totals **708 checks and 40 independent two-process race pairs**. The [matrix summary](results/final-review/native-packaged/summary.json) records no failures and the matching release checksum. PHP 8.5 logs retain dependency/older-core deprecations and intentionally injected database errors; no plugin runtime warning was found in the final security suites.

WPCS, PHPCompatibilityWP, actual PHP 7.4 syntax checks, JavaScript syntax, Composer audit, and npm audit passed. The development dependency audits reported no known advisories. A separate 1.0.0-to-1.0.1 upgrade fixture preserved content and reversible history. Earlier 10,000-post performance measurements remain documented in [test-results.md](test-results.md); they were not rerun for this review.

## WordPress.org readiness

Plugin Check 2.1.0 reported **“Checks complete. No errors found.”** for both default and experimental checks against the installed ZIP on WordPress 7.1.4 under PHP 7.4 and PHP 8.5. No CLI ignore-warning/error options were used. See the [saved checker logs](results/final-review/native-packaged/).

Verified matching version/header/stable-tag metadata, GPL license, text domain, regenerated translation template, readable bundled source, no external runtime services or telemetry, disclosed local history storage, opt-in data removal, and an archive excluding development tools, fixtures, secrets, and dependencies. Every ZIP entry matches reviewed source bytes; repeated builds produced the same checksum. See the [package manifest](results/final-review/package.json).

The review used the [WordPress.org plugin guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/), [WordPress accessibility standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/accessibility/), and [WordPress a11y guidance](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-a11y/). Automated checks cover only part of accessibility, as explained in [Playwright's accessibility testing guidance](https://playwright.dev/docs/accessibility-testing).

The package is ready for site-specific staging acceptance and WordPress.org submission review. Directory approval remains a decision of the WordPress.org reviewers. Representative third-party plugins, editorial content, assistive technology, and hosting behavior remain site-specific acceptance checks; this review is not a guarantee for every installation.

All review MySQL/HTTP processes were stopped after saving results. Disposable native databases/sites were removed; the user's linked PHP runtime was not changed.
