=== Kreativ Link Audit and Editorial Suggestions ===
Contributors: anolaru
Tags: internal links, orphaned content, link suggestions, content audit
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.5
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Audit internal content links, find orphaned posts, and review local link suggestions with safe insertion previews and precise undo.

== Description ==

Kreativ Link Audit and Editorial Suggestions analyzes links in stored published posts, pages, and enabled public post types. No external service, account, tracking, or paid upgrade is required.

* Resumable batched scans with pause, resume, cancellation, and saved progress.
* Dashboard, orphaned content, weak links, and a searchable link explorer.
* Local deterministic suggestions using title, category, tag, and keyword overlap.
* Contextual previews followed by explicit administrator confirmation.
* One-click insertion for eligible suggestions scoring at least 90, with undo in History.
* Filter for high-scoring suggestions with an insertion point.
* Adds a separate related-link paragraph without changing existing text.
* Change history with conservative undo.
* Filtered UTF-8 CSV exports with spreadsheet formula protection.
* Site-local settings, indexes, and permissions on multisite.

No front-end filtering or automatic content changes are performed. Scan results are editorial signals, not search-engine ranking scores.

Analysis includes stored anchor elements that resolve to published local posts. Counts exclude self-links, which are reported separately. Menus, theme templates, runtime shortcode output, builder metadata, redirects, external backlinks, and media URLs are outside this analysis. Incoming counts count individual links, not unique referring posts. Orphaned means no incoming content links were detected, not that a page is inaccessible.

Suggestions use bounded indexed candidate sets rather than comparing every post with every other post. Frequently shared terms consider at most 120 recent indexed posts per term, so suggestions are deliberately not exhaustive. English stop words and a small Romanian list are provided; developers can extend the list with the kreativ_ilm_stop_words filter.

== Installation ==

1. Upload the plugin folder to /wp-content/plugins/, or install the ZIP through Plugins > Add New > Upload Plugin.
2. Activate Kreativ Link Audit and Editorial Suggestions.
3. Open Internal Links Manager > Settings and choose the public post types to analyze.
4. Open Internal Links Manager > Dashboard and select Complete refresh.
5. Review reports and suggestions. Preview an insertion, or select Add link for an eligible high-scoring suggestion. The plugin adds a new related-link paragraph at the end of the source post. Undo is available in History while the post remains unchanged.

== Frequently Asked Questions ==

= Does a scan change content? =
No. Only a user-initiated insertion or undo changes a post. Each operation requires administrator access, permission to edit the source post, and a valid nonce.

= What can automatic insertion edit? =
The plugin appends a new paragraph containing the destination title and link. Existing content is preserved. Eligibility still requires a unique matching phrase in supported content; complex HTML, shortcodes, builder content, unsupported blocks, and ambiguous phrases require manual editing.

= How does undo work? =
Each insertion has an operation marker and an exact stored patch. Undo removes the new paragraph when the post has not changed since insertion. If the post has changed, remove the paragraph manually. Earlier links retain their original undo checks.

= Will it work on large sites? =
Scans use keyset pagination, configurable batches, bounded candidate selection, and indexed custom tables. Actual timings depend on hosting and content. See the source repository's testing notes for measured results and reproducible load scripts. No shared-hosting performance guarantee is implied.

= Can scans continue with this page closed? =
Active scans continue through WordPress cron when the site receives traffic. An external server cron can run WordPress scheduled events on quiet sites. Paused scans remain paused. Incremental updates are queued after saves and can be processed from the dashboard or cron. A complete refresh is required after changing analysis settings or the global permalink structure.

= How are URL exclusions interpreted? =
Each nonempty line is a case-sensitive literal fragment of a stored href, not a regular expression or wildcard. Matching links are excluded from analysis, but duplicate-link checks always examine all stored links before inserting.

= What happens on uninstall? =
Data is retained by default. Enable Delete plugin data on uninstall to remove this site's analysis tables, settings, and history. Inserted links remain in published content. Each site controls its own removal setting on multisite. Deactivation stops scheduled work and retains analysis.

== Privacy ==

The plugin makes no external requests and collects no telemetry. Analysis and change history stay in the site's WordPress database. History stores post IDs, administrator IDs, timestamps, hashes, and reversible link patches. WordPress revisions remain compatible. CSV exports are initiated by administrators.

== Changelog ==

= 1.0.5 =
* Add suggested links in a separate paragraph, preserving existing post text.
* Rename the admin menu to Internal Links Manager.

= 1.0.4 =
* Add one-click insertion and filtering for eligible suggestions scoring at least 90.

= 1.0.3 =
* Update contributor and author information.

= 1.0.2 =
* Adopted a distinctive plugin name and text domain for the WordPress.org review.

= 1.0.1 =
* Hardened character-reference boundaries, ambiguous-anchor detection, malformed text handling, and CSV output.
* Improved keyboard navigation, dialog focus containment, status announcements, touch targets, and responsive reports.
* Preserved edit feedback until users explicitly refresh reports.
* Verified database tables, columns, and indexes before completing setup, with controlled recovery after failures.

= 1.0.0 =
* Initial release: batched content-link analysis, reports, local suggestions, preview-bound insertion, precise undo, settings, and CSV export.
