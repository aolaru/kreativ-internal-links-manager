# Security and content integrity

## Authorization

All administration pages, site-wide scans, exports, and AJAX actions require `manage_options`. AJAX actions require POST and a valid `kreativ_ilm` nonce. CSV exports require their separate export nonce. Insertion and undo additionally check `edit_post` for the source. A nonce is never treated as authorization. Only published, enabled public content is reported; live joins exclude unpublished or newly excluded content from stale rows.

## Preview and save

A preview is a 15-minute server-side transient bound to the administrator, source hash, destination permalink, precise original text span, and generated operation UUID. The client submits that UUID, not arbitrary replacement HTML. On confirmation the plugin rechecks capabilities, WordPress editor locks, publication status, permalink, source bytes, uniqueness, and existing destinations. Duplicate checks ignore analysis URL exclusions.

An expiring compare-and-swap lease serializes plugin operations on a source. A database row lock protects the source during hash validation and the WordPress save. Transaction start, row-lock acquisition, journal writes, and commit results are checked; a failure aborts the operation and attempts rollback. The original text patch and exact inserted HTML are journaled inside the same transaction as the post update. Revision APIs remain enabled. Unexpected save-filter transformations cause rollback. A retry after a committed insertion returns the existing operation, preventing duplicate insertion.

Native MySQL tests inject failures at transaction start, row locking, history update, and commit for both insertion and undo. Separate PHP workers are terminated with SIGKILL after updating the source within an uncommitted transaction. Fresh connections verify that content and history rolled back, that the abandoned lease blocks premature retries, and that expiry permits safe recovery. These tests do not establish behavior under every database-server failover or transport-reconnection timing.

Transactional storage is required for automatic editing. This protects against a failed database write; it cannot reverse arbitrary external effects performed by other plugins' hooks. Normal WordPress concurrent-editor behavior still applies to other writers; the plugin honors editor locks and checks its own source inside the transaction.

## Lossless patches and undo

The editor tokenizes supported HTML and retains byte offsets. It modifies one text span using `substr_replace`, after a structural and unique-phrase check that includes overlapping matches. Character references cannot be split or crossed by an automatic patch; malformed UTF-8 is refused. Preview snippets retain complete character boundaries. DOM serialization and unrestricted article-wide string replacement are never used for content edits. Gutenberg comments/attributes remain byte-for-byte unchanged.

Each inserted anchor carries `data-kreativ-ilm="operation-uuid"`. Undo requires the exact stored anchor HTML and one marker, then validates the resulting text location. It removes only that one link and refuses ambiguous modifications. Original article snapshots are never restored over later editorial work.

## Queries, exports, and privacy

Custom-table names and SQL aliases/operators are validated or fixed. Variable values use prepared queries or database APIs. Output is escaped by context; preview HTML is shown as text, not executed. CSV cells that begin with formula or control prefixes receive a protective apostrophe; invalid UTF-8 cells become empty. Exports stream 250 rows at a time and use UTF-8 with a BOM.

Installation is only marked complete after required tables, columns, and index names are present. Setup failure leaves the version unset, registers no plugin services, and displays an escaped notice to administrators. WordPress database-error display settings still govern underlying database diagnostics.

There are no external runtime requests, telemetry, account registrations, advertisements, or front-end content filters. History contains administrator IDs, timestamps, post IDs, hashes, and reversible link patches. Data removal is opt-in per site and leaves published content untouched.

Security issues should be reported privately to the plugin maintainer through the repository's established private reporting channel, when one is configured. Do not put sensitive site content or credentials in public issues.
