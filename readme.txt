=== Kreativ Link Audit and Editorial Suggestions ===
Contributors: anolaru
Tags: internal links, orphaned content, link suggestions, content audit
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.6
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find orphaned content, review relevant internal link suggestions, and add links with confidence.

== Description ==

See where your content needs internal links and find relevant posts to connect. Everything runs on your site—no external service, account, or tracking required.

* Find orphaned content and posts with few internal links.
* Explore incoming and outgoing links across published content.
* Review suggestions based on titles, categories, tags, and content.
* Preview an insertion or add an eligible high-scoring link in one click.
* Add links as a new related-content paragraph, preserving existing text.
* Undo eligible changes from History and export reports as CSV.
* Run resumable scans across posts, pages, and enabled public post types.

Scans never change posts. Suggestions are editorial signals, not search rankings. Analysis covers stored content links; it does not include navigation menus, theme templates, rendered shortcodes, or page-builder metadata. An orphaned post may still be reachable through other routes.

Suggestions use a bounded selection of candidates and may not include every relevant post. See the FAQ for insertion, undo, and scan limitations.

== Screenshots ==

1. Dashboard showing scan status and internal-link overview.
2. High-scoring suggestions with preview and one-click actions.
3. Orphaned content report with filters and suggested links.

== Installation ==

1. Upload the plugin folder to /wp-content/plugins/, or install the ZIP through Plugins > Add New > Upload Plugin.
2. Activate Kreativ Link Audit and Editorial Suggestions.
3. Open Internal Links Manager > Settings and choose the public post types to analyze.
4. Open Internal Links Manager > Dashboard and select Complete refresh.
5. Review reports and suggestions. Preview an insertion, or select Add link for an eligible high-scoring suggestion. The plugin adds a related-link paragraph at the end of the source post. Undo is available in History when the paragraph remains unchanged and safely placed.

== Frequently Asked Questions ==

= Does a scan change content? =
No. Only a user-initiated insertion or undo changes a post. Each operation requires administrator access, permission to edit the source post, and a valid nonce.

= What can automatic insertion edit? =
The plugin appends a new paragraph containing the destination title and link. Existing content is preserved and a matching phrase is not required. Complex HTML, shortcodes, builder content, and unsupported blocks require manual editing.

= How does undo work? =
Each insertion has an operation marker and an exact stored patch. Undo removes an unchanged related paragraph if it remains at a safe content boundary, preserving other supported edits. If it was modified, duplicated, or moved to an unsafe location, remove it manually. Earlier links retain their original undo checks.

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

= 1.0.6 =
* Allow safe paragraph insertion without an existing matching phrase.
* Preserve supported later edits when undoing an unchanged related paragraph.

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
