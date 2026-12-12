# Changelog

## 1.0.6 — Unreleased

- Allow related paragraphs in supported content without requiring an existing matching phrase.
- Preserve supported later edits when undoing an unchanged paragraph at a safe boundary.

## 1.0.5 — 2026-11-24

- Add links in a new related-content paragraph, preserving existing post text.
- Require an unchanged post when undoing a newly added paragraph.
- Rename the admin menu to Internal Links Manager.

## 1.0.4 — 2026-11-24

- Add one-click insertion and a filter for eligible high-scoring suggestions.

## 1.0.3 — 2026-11-20

- Update contributor and author information.

## 1.0.2 — 2026-11-11

* Renamed the plugin to Kreativ Link Audit and Editorial Suggestions, with the `kreativ-link-audit-suggestions` text domain and package slug, in response to WordPress.org review feedback.
* Preserved the existing database tables, options, scan state, and history identifiers.

## 1.0.1 — 2026-10-30

* Prevent insertion inside character references and ambiguous overlapping phrases; reject malformed UTF-8 and keep preview snippets on complete character boundaries.
* Harden CSV formula protection for malformed text on PHP 7.4 and reject invalid export reports with HTTP 400. Require POST for authenticated AJAX actions.
* Verify required database columns and indexes before marking installation complete; show controlled administrator feedback and recover after setup failures.
* Add contextual action names, untitled-post labels, row headers, named keyboard-scrollable report regions, proper checkbox groups, and visible focus indicators.
* Improve small-screen controls, target sizes, dialog focus containment/restoration, keyboard scan controls, and WordPress screen-reader announcements.
* Keep insertion, undo, and scan feedback visible until an explicit report refresh, and preserve focus during background updates.
* Add security, upgrade, HTTP, keyboard, and automated accessibility regressions. Build the release ZIP from the declared plugin version.

## 1.0.0 — 2026-10-30

* Added batched internal-link scanning, incremental indexing, reports, local suggestions, reviewed insertion, precise undo, settings, and CSV exports.
* Verified the release on WordPress 6.2 and 7.1.4 with actual PHP 7.4.33 and 8.5.3 against native MySQL 8.4.13.
* Fixed unchecked transaction start, source row-lock, and commit failures in insertion and undo. Failed database operations now abort and attempt rollback.
* Fixed unchecked transaction boundaries when replacing a post's link index, preserving the previous index when the transaction fails.
* Added native strict-mode and nontransactional-storage tests, SQL failure injection, independent-process races, SIGKILL recovery, and a reproducible MySQL/PHP matrix runner.
