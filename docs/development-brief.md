# CODEX DEVELOPMENT PROMPT
## Kreativ Internal Link Manager — WordPress Plugin v1.0.0

You are a senior WordPress plugin developer specializing in secure, high-performance, WordPress.org-compliant plugins.

Build a complete, production-quality WordPress plugin named **Kreativ Internal Link Manager**.

Do not create mockups, pseudocode, or placeholder functionality. Implement real, working features with maintainable PHP, JavaScript, and CSS.

Work within the existing repository if one is provided. Otherwise, initialize a new WordPress plugin project.

## 1. Plugin Identity

- Plugin Name: Kreativ Internal Link Manager
- Plugin Slug: `kreativ-internal-link-manager`
- Version: 1.0.0
- Author: Kreativ
- Author URI: https://kreativwp.com/
- License: GPL-2.0-or-later
- Text Domain: `kreativ-internal-link-manager`
- Minimum WordPress version: 6.2
- Minimum PHP version: 7.4

Use the official WordPress coding standards and plugin development guidelines.

Design the plugin for eventual publication on WordPress.org.

## 2. Core Philosophy

The plugin must be:

- 100% free and fully functional.
- Lightweight and fast.
- Privacy-friendly.
- Independent of external services.
- Compatible with shared WordPress hosting.
- Suitable for sites with 10,000+ posts.
- Easy for nontechnical users.
- Safe, reversible, and conservative when modifying content.

No external AI APIs, SaaS services, telemetry, tracking, advertisements, or account registration.

Never modify front-end content automatically without explicit administrator approval.

## 3. Main Dashboard

Create a WordPress admin menu:

**Internal Links → Dashboard**

Display the following statistics:

- Total analyzed posts.
- Total internal links.
- Average internal links per post.
- Posts without incoming internal links.
- Posts with fewer than 2 incoming links.
- Posts with excessive outgoing links.
- Total available link suggestions.
- Last completed scan time.

Make all statistics clickable and connect them to relevant filtered reports.

Use native WordPress styling with lightweight custom enhancements.

The interface should look professional, modern, and consistent with WordPress administration.

Include an overall content-linking health summary.

Do not present an arbitrary health score as a real SEO ranking factor.

## 4. Internal Link Scanner

Build an efficient internal-link analysis engine.

Analyze:

- Published posts.
- Published pages.
- Public custom post types, where enabled by the user.

Detect internal links in supported stored content and count:

- Incoming internal links.
- Outgoing internal links.
- Unique linked destination posts.
- Links pointing to the current post itself.

Resolve internal URLs to actual WordPress post IDs wherever possible.

Support:

- Relative URLs.
- Absolute URLs.
- HTTP and HTTPS variations for the same local site.
- Trailing slash variations.
- URL-encoded paths.
- Canonical permalink structures.
- WordPress subdirectory installations.

Do not mistake external domains with similar names for internal links.

Use the site's configured home URL and validate host boundaries.

Normalize URLs carefully without merging distinct resources.

Prefer reliable WordPress URL resolution, with caching and bounded lookup costs.

### Important

The scan must not overload WordPress.

Implement:

- Incremental batch processing.
- Configurable batch size, initially 25 posts.
- AJAX or REST-driven scan continuation.
- Progress indicator.
- Pause and resume.
- Cancellation.
- Stored scan status.
- Safe recovery after interruption.
- Avoidance of duplicate concurrent jobs.
- A complete refresh option.

Never analyze all posts in one PHP request.

Use stable identifiers and predictable batch ordering.

A scan should remain usable on shared hosting with 10,000+ posts.

## 5. Orphaned Content Report

Create:

**Internal Links → Orphaned Content**

Display published content with zero detected incoming links.

Show:

- Post title.
- Post type.
- Publication date.
- Last modified date.
- Incoming link count.
- Outgoing link count.
- Number of suggested linking opportunities.
- Edit Post action.
- View Post action.
- View Suggestions action.

Provide:

- Pagination.
- Search.
- Sorting.
- Filters by post type.
- Filters by date.

Clearly explain that an orphaned post means no incoming internal content links were detected by this plugin. It does not necessarily mean the page is inaccessible to users or search engines.

## 6. Weakly Linked Content

Create:

**Internal Links → Weak Links**

Identify content with fewer than a configurable number of incoming internal links.

Default threshold: 2.

Allow sorting by:

- Incoming links.
- Outgoing links.
- Publication date.
- Last modification date.

Allow filtering by categories, tags, and supported post types.

Provide a direct link to suggested improvements.

## 7. Intelligent Link Suggestions

This is the plugin's most important feature.

Implement a local, deterministic suggestion engine without external APIs.

Analyze relationships between posts using:

- Title similarity.
- Shared categories.
- Shared tags.
- Shared significant keywords.
- Relevant textual context.
- Existing links.

Use a weighted relevance score.

Suggested starting weights:

- Title relevance: 35%.
- Shared categories: 25%.
- Shared tags: 15%.
- Keyword overlap: 25%.

Normalize scores and make them explainable.

Do not label this engine as AI-powered.

Provide suggestions such as:

Source: "Best Free Display Fonts"

Destination: "Modern Sans Serif Fonts"

Suggested anchor text: "modern sans serif fonts"

Explain the relationship using short labels, for example:

"Shared category and matching title keywords."

Avoid:

- Self-links.
- Duplicate suggestions.
- Existing source-to-destination links.
- Stop words.
- Generic anchors such as "click here."
- Excessively repeated anchor text.
- Poorly relevant matches.
- Unsupported or noneditable content.

Suggestions must be based on meaningful matching signals, not random keyword insertion.

### Performance Requirements

Do not compare every post with every other post.

Use indexed candidate generation, category/tag narrowing, and bounded relevance scoring.

Limit candidate sets and cache analysis results.

Ensure that large websites can generate suggestions without expensive database-wide pairwise comparisons.

## 8. Contextual Link Placement

For every suggestion, display:

- Source post.
- Target post.
- Relevance score.
- Suggested anchor text.
- Matching contextual passage.
- Reason for suggestion.
- Preview action.

Where a suitable, existing plain-text phrase occurs in the source article, allow the administrator to insert a link around that phrase.

### Critical Content Safety

Implement conservative insertion behavior.

- Never insert links inside existing hyperlinks.
- Never modify HTML attributes.
- Never alter script, style, code, preformatted, or shortcode content.
- Never modify block attributes or block comments.
- Never break Gutenberg block structure.
- Never modify page-builder-generated content.
- Never link partial words.
- Never insert duplicate links to an existing destination.
- Never create a link if the anchor phrase is ambiguous.
- Never replace text based only on unrestricted string substitution.

Use structure-aware HTML and Gutenberg-aware parsing where appropriate.

For unsupported or complex block structures, show a suggestion without offering automatic insertion.

Provide a precise preview of the proposed change before writing.

If a content location cannot be identified safely, disable the insertion action and explain why.

## 9. One-Click Link Insertion

Create an **Insert Link** button.

Workflow:

1. Administrator reviews the suggestion.
2. Plugin displays the proposed insertion.
3. Administrator confirms.
4. Plugin validates permissions and nonce.
5. Plugin verifies that the source content has not changed since preview.
6. Plugin inserts the link.
7. Plugin saves the post using supported WordPress APIs.
8. Plugin records the action.
9. Plugin refreshes affected link statistics.

Before writing, store the original content version or a reversible revision reference.

Handle save failures without leaving partial modifications.

The operation must be idempotent and must not insert duplicates when repeated.

## 10. Undo and Change History

Create:

**Internal Links → History**

Track plugin-initiated modifications:

- Date and time.
- Administrator.
- Source post.
- Target post.
- Anchor text.
- Action status.
- Undo availability.

Provide an Undo action.

Undo must remove only the specific link inserted by the plugin.

It must not restore an entire old post version if that would overwrite later editorial changes.

Use a precise reversible patch, stable operation identifier, or equivalent safe mechanism.

If the content has subsequently changed and the exact modification cannot be located unambiguously, refuse automatic undo and explain why.

Do not overwrite newer edits.

Keep WordPress revisions enabled and compatible.

## 11. Link Explorer

Create:

**Internal Links → Link Explorer**

Display a searchable table showing:

- Post title.
- Incoming link count.
- Outgoing link count.
- Unique outgoing destinations.
- Link status.
- Available suggestions.

Clicking a post opens its link details.

Include:

- Incoming links from other posts.
- Outgoing links to other posts.
- Source and destination titles.
- Anchor text, when extractable.
- Edit source action.

Use paginated queries and efficient indexed storage.

## 12. Settings

Create:

**Internal Links → Settings**

Include:

- Enabled post types.
- Scan batch size.
- Weak-link threshold.
- Maximum suggestions per post.
- Minimum suggestion score.
- Excluded categories.
- Excluded post IDs.
- Excluded URL patterns.
- Scan cache refresh controls.
- Optional scheduled scan frequency.
- Data removal on uninstall.

Use the WordPress Settings API.

Recommended defaults should be safe and conservative.

## 13. Export

Provide CSV export for:

- Orphaned content.
- Weakly linked content.
- Complete internal-link reports.
- Suggestions.
- Change history.

CSV must be UTF-8 compatible and spreadsheet-safe.

Prevent CSV formula injection.

Only authorized users may export data.

## 14. Technical Architecture

Use modular, object-oriented PHP where it improves maintainability.

Suggested structure:

```text
kreativ-internal-link-manager/
├── kreativ-internal-link-manager.php
├── readme.txt
├── LICENSE
├── uninstall.php
├── includes/
│   ├── class-plugin.php
│   ├── class-activator.php
│   ├── class-scanner.php
│   ├── class-url-resolver.php
│   ├── class-link-index.php
│   ├── class-suggestion-engine.php
│   ├── class-content-editor.php
│   ├── class-history.php
│   ├── class-admin.php
│   └── class-settings.php
├── admin/
│   ├── css/
│   ├── js/
│   └── views/
├── tests/
└── languages/
```

This is a suggested structure; adjust it when justified.

Use WordPress database APIs.

Use custom database tables where necessary for scalable link indexing, suggestion caching, and operation history.

Create indexes for:

- Source post ID.
- Target post ID.
- Scan generation.
- Suggestion source and target IDs.
- History operation ID.

Use `$wpdb->prepare()` for dynamic SQL values and safely validate SQL identifiers.

Database schema migrations must be versioned and idempotent.

Avoid unbounded autoloaded options and excessive postmeta rows.

Do not introduce Composer runtime dependencies unless absolutely necessary.

No external JavaScript CDN dependencies.

## 15. Incremental Updates

When a post is created, updated, trashed, or deleted, invalidate affected link-index data.

Support incremental rescanning instead of always requiring a full scan.

Account for permalink changes and taxonomy changes where relevant.

Avoid infinite loops when plugin-generated content updates trigger WordPress save hooks.

Do not perform expensive full scans in save hooks.

## 16. Security

Follow WordPress.org security requirements.

Implement:

- Capability checks.
- Nonce verification.
- Input validation.
- Input sanitization.
- Context-appropriate output escaping.
- Secure REST/AJAX permission callbacks.
- Prepared SQL queries.
- Protection against CSRF.
- Protection against stored and reflected XSS.
- Protection against SQL injection.
- Safe CSV output.
- Secure plugin-generated content updates.

Require an appropriate edit capability for modifying source posts.

Require administrative permissions for site-wide scans, settings, and exports.

Do not assume a nonce provides authorization.

Do not expose private or unpublished content in reports available to unauthorized users.

## 17. Compatibility

Support:

- Gutenberg block editor.
- Classic Editor.
- Standard posts and pages.
- Public custom post types.
- Common permalink configurations.
- WordPress multisite, with site-local storage and permissions.

Prioritize interoperability with SEO plugins rather than integrating into their private APIs.

Do not modify SEO metadata or canonical tags.

Do not automatically alter theme templates.

Avoid conflicts with other Kreativ plugins.

Prefix all global identifiers and use the `kreativ-internal-link-manager` text domain.

## 18. Quality Assurance

Create meaningful automated tests.

Test cases must include:

- Empty WordPress installation.
- 10 posts.
- 1,000 posts.
- 10,000 posts with representative fixture content.
- Orphan detection.
- Multiple links to the same destination.
- Internal versus external URLs.
- Relative and absolute URLs.
- Changed permalinks.
- Unicode text.
- Gutenberg content.
- Classic Editor content.
- Existing nested HTML markup.
- Link insertion.
- Duplicate insertion prevention.
- Undo after normal edits.
- Undo after conflicting edits.
- Interrupted scan resume.
- Concurrent scan attempts.
- Access by unauthorized users.
- Plugin deactivation and reactivation.
- Plugin uninstall.

Where a full benchmark environment is unavailable, provide reproducible load-test scripts and clearly mark unexecuted tests.

Do not claim performance targets have been met without measuring them.

## 19. Admin Experience

The interface must be:

- Clean and uncluttered.
- Responsive.
- Keyboard accessible.
- Consistent with WordPress admin styles.
- Compatible with light and dark browser preferences where practical.
- Clear about scan progress and errors.

Use native WordPress components whenever appropriate.

Provide useful empty states, loading indicators, and error messages.

Do not include aggressive upsells, intrusive notices, or promotional banners.

## 20. Localization and Accessibility

Make all user-facing strings translatable.

Follow WordPress internationalization conventions.

Provide proper labels, focus behavior, accessible tables, and meaningful status messages.

Follow WCAG 2.2 AA principles where applicable.

## 21. WordPress.org Readiness

Include:

- Valid plugin header.
- WordPress.org-compatible `readme.txt`.
- GPL-compatible licensing.
- Proper version information.
- Installation instructions.
- FAQ.
- Changelog.
- Accurate feature descriptions.
- Privacy statement.
- Uninstall behavior.
- No unnecessary external requests.
- No tracking or hidden data collection.

Run WordPress Plugin Check where the environment supports it.

Fix actionable errors and warnings.

Do not invent test results or claim guaranteed approval.

## 22. Acceptance Criteria

Version 1.0.0 is complete only when:

1. Plugin installs and activates without errors.
2. Scanner identifies internal links accurately.
3. Orphaned posts appear in the dashboard.
4. Incoming and outgoing counts are correct for supported content.
5. Suggestions are relevant and explainable.
6. Administrators can preview contextual link insertions.
7. Supported insertions preserve content and block structure.
8. Administrators can safely undo plugin-created links.
9. Scan processing works in batches.
10. Reports are searchable and paginated.
11. CSV exports work correctly.
12. Security and permission checks are implemented.
13. No external services are required.
14. Existing unrelated post content remains unchanged.
15. Automated tests cover critical behavior.
16. Plugin Check has been run when available, and findings are documented.

## 23. Development Workflow

Implement in phases:

**Phase 1 — Foundation**
- Plugin bootstrap.
- Database schema.
- Admin navigation.
- Settings.

**Phase 2 — Scanning**
- URL resolution.
- Content parsing.
- Batched scanner.
- Incremental indexing.

**Phase 3 — Reporting**
- Dashboard.
- Orphaned content.
- Weak links.
- Link Explorer.
- CSV export.

**Phase 4 — Suggestions**
- Candidate selection.
- Relevance scoring.
- Anchor text detection.
- Suggestion previews.

**Phase 5 — Safe Editing**
- One-click insertion.
- Content conflict detection.
- Change history.
- Undo.

**Phase 6 — Release Quality**
- Automated tests.
- Performance benchmarking.
- Accessibility.
- Security review.
- WordPress Plugin Check.
- Documentation.

Keep the plugin installable and functional at every phase.

Do not silently simplify or remove features. If a requirement cannot be implemented safely, report the limitation and implement a safe fallback.

## 24. Final Deliverables

Produce:

1. Complete WordPress plugin source code.
2. Installable plugin ZIP.
3. WordPress.org-compatible readme.
4. Automated tests.
5. Reproducible performance test instructions.
6. Security and compatibility notes.
7. Version 1.0.0 changelog.
8. Summary of implemented features.
9. Known limitations.
10. Actual test results, clearly distinguishing executed tests from unexecuted ones.

Start by inspecting the repository and establishing the architecture. Then implement the plugin in the specified phases.

Prioritize correctness, data integrity, security, and WordPress.org compliance over feature quantity.

**The final result must be a genuinely useful, reliable WordPress plugin, not an experimental prototype.**