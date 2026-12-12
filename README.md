# Kreativ Link Audit and Editorial Suggestions

A WordPress plugin for auditing internal content links and making reviewed, reversible editorial improvements. Version 1.0.4, GPL-2.0-or-later. Requires WordPress 6.2+ and PHP 7.4+; there are no runtime Composer dependencies or external services.

## Install

Build with `python3 tools/build.py`, then upload `dist/kreativ-link-audit-suggestions-1.0.4.zip` through **Plugins → Add New → Upload Plugin**. Open **Internal Links → Settings**, choose the public post types, then start **Complete refresh** on the Dashboard. A full scan never changes published content.

The repository itself is also an installable plugin directory. Development tools, tests, Composer packages, and Git files are omitted from the release ZIP.

If you installed the earlier 1.0.1 review build, deactivate it before activating the renamed package. WordPress treats the new folder and main file as a separate plugin. Both versions use the same existing settings, analysis tables, and undo history; do not activate both at once. Back up the site before switching and verify the existing reports and history on staging.

## Implemented

* Versioned site-local custom tables for documents, individual link edges, indexed relevance features, suggestions, dirty work, and reversible operation history.
* Keyset-paginated scan phases: index, stale-record cleanup, and suggestions. Checkpoints after each post; atomic expiring job leases; pause, resume, cancellation, and cron continuation.
* Site-bound URL resolution through WordPress, including relative/query-relative URLs, Unicode paths, HTTP/HTTPS variants, subdirectory installations, plain and pretty permalinks, and separate self-link counts.
* Clickable dashboard metrics, editorial health summary, orphan and weak-link reports, incoming/outgoing explorer details, search, sorting, dates, taxonomy filters by name or ID, and pagination.
* Deterministic indexed candidate generation, weighted title/category/tag/keyword overlap, explainable score components, contextual anchor detection, and manual-review fallbacks.
* User-bound previews, one-click insertion for eligible suggestions scoring at least 90, content fingerprints, source editing permissions, WordPress editor locks, transactional saves through WordPress APIs, revisions, duplicate prevention, operation history, and precise undo.
* UTF-8 CSV exports for all five report types, with spreadsheet formula protection.
* Settings API controls for exclusions, resource limits, scheduled full scans, and optional data removal.
* Translation template and responsive native admin controls. Dialogs use native keyboard focus containment and escaped text previews.

## Architecture

The bootstrap registers a small namespaced autoloader. `Plugin` owns hooks; `Activator` owns migrations; `Scanner` owns persisted jobs. `URL_Resolver` and `Content_Parser` analyze stored content. `Link_Index` owns graph storage and report predicates; `Suggestion_Engine` uses indexed features; `Content_Editor` owns previews and patches. `Records`, `Export`, `Settings`, and `Admin` implement the administrative workflows.

All table identifiers come from a fixed suffix allowlist plus the trusted WordPress table prefix. Dynamic values use `$wpdb->prepare()` or the WordPress insert/update/delete APIs. Sort directions, SQL operators, and aliases are validated. Source-local PHPCS annotations explain reviewed identifier interpolation and direct queries against dedicated tables; they do not permit unprepared user input.

Scans expose a live, gradually refreshed index. Reports explicitly warn about incomplete scans and pending incremental updates. Incoming counts count individual links from other eligible posts; outgoing counts exclude self-links. Unique destination and self-link counts are separate. Excluded/unpublished content cannot appear through stale report rows because queries check current publication status and enabled types.

WordPress save/taxonomy/delete hooks enqueue work and invalidate suggestions. Existing referring sources are queued when a destination changes. Incremental work also refreshes a bounded related candidate set. A global permalink or settings change requests a complete refresh. There is no front-end content filter.

## Editing boundaries

Automatic insertion appends a new related-link paragraph with the destination title, leaving existing content unchanged. The source must have supported, safely editable content; no existing matching phrase is required. The plugin does not serialize the article through DOM.

Core paragraphs, headings, lists/list items, quotes, groups, columns/columns, separators, and images can coexist in supported content; image figures remain protected. Unknown blocks, shortcodes, known builder metadata/markers, malformed or complex HTML, and articles larger than 1 MiB receive manual-review suggestions. Builder provenance cannot be inferred from otherwise indistinguishable ordinary HTML; the editor conservatively recognizes known markers and never renders builder metadata.

Undo removes an unchanged related paragraph when it remains at a safe content boundary, preserving other supported edits. Modified, duplicated, or unsafe paragraphs require manual removal. Links inserted by earlier versions retain their original undo checks. Removing plugin data does not remove links from posts.

Automatic editing requires InnoDB for the WordPress posts table and plugin history table, or the official SQLite integration used in tests. On nontransactional storage, use manual editing. Third-party save hooks can have external side effects that a database rollback cannot reverse; the plugin rejects unexpected content transformations and does not attempt to undo another plugin's external actions.

## Operational limits

* This is a stored-content audit. It does not crawl menus, templates, runtime shortcodes, redirects, external backlinks, attachment resources, or builder metadata.
* Candidate generation considers up to 20 tokens per feature group, 120 recent indexed posts per token, and 120 scored candidates per source. It is deliberately bounded and not exhaustive.
* Suggestions cache up to the configured 1–20 results per source; English and a small Romanian stop-word set are supplied. Extend `kreativ_ilm_stop_words` for other languages.
* Each batch permits at most 1,000 uncached WordPress URL resolutions. An unusually link-heavy batch pauses with an error rather than silently omitting links. Reduce the batch size; exceptionally large individual posts may need exclusion and manual review.
* A batch stops after eight seconds between posts; a single post cannot be preempted mid-analysis. Measured fixture timings are not hosting guarantees.
* Cron depends on site traffic. For dependable background progress, invoke WordPress cron from the hosting scheduler. Paused/error scans remain paused until reviewed. Full scan frequency defaults to disabled.
* Settings changes during a scan preserve the refresh-needed notice. Run a fresh complete scan to reconcile that configuration.
* Incremental updates repair previously indexed relationships. A complete refresh is needed to discover references to a destination URL that previously could not be resolved, such as a newly published destination.
* History reports follow the enabled published-content scope. Entries hidden by unpublishing or excluding a post remain in the database. Re-enable that scope before automatic undo, or edit the post manually.
* CSV exports read bounded live pages of results; concurrent editorial changes or scans can change the report while it streams.
* Multisite storage and capabilities are site-local. Existing sites provision lazily; there is no network-wide scan/report UI. Network activation does not enumerate the entire network in one request.

## Development and verification

See [TESTING.md](TESTING.md) for reproducible commands and [test-results.md](docs/test-results.md) for executed checks and measured load results. The [final review](docs/final-review.md) covers security, accessibility, and WordPress.org readiness for version 1.0.1. [SECURITY.md](SECURITY.md) records the editing and permission model.

```sh
composer install
composer lint
composer compatibility
find includes -name '*.php' -print0 | xargs -0 -n1 php -l
node --check admin/js/admin.js
python3 tools/build.py
```

The release ZIP has passed the native MySQL 8.4.13 matrix on PHP 7.4.33 and 8.5.3 with WordPress 6.2 and 7.1.4, including HTTP, multisite, transaction-failure, concurrency, and forced-process-termination checks. See the verification report for the exact package checksum and remaining coverage limits. Passing automated checks does not establish WordPress.org approval or validate every site's third-party plugins and content.
