# WordPress.org naming review — version 1.0.2

Proposed display name: **Kreativ Link Audit and Editorial Suggestions**. Proposed slug and text domain: `kreativ-link-audit-suggestions`. This is the example suggested in the November 11, 2026 review. The owner confirmed that Kreativ is their brand. Initial exact-name searches did not identify a matching listing; this is not proof of name or trademark availability, and WordPress.org makes the final decision.

The plugin header, readme, plugin file, package folder, text domain, translation template, and build/test tooling were updated. Existing `kreativ_ilm_` database tables, options, hooks, operation markers, and undo history remain in place. The earlier optional `kreativ` contributor credit has not been changed.

The [version 1.0.2 ZIP](../dist/kreativ-link-audit-suggestions-1.0.2.zip) has SHA-256 `7bd97bc6818f2d42814bf146b2c9ab7c05538d14c1bb51e0ef03fb531a81debd`. All 20 packaged files matched source and contained no old slug references.

The packaged release passed the full [native matrix](results/rename-review/native-packaged/summary.json) on PHP 7.4.33 and 8.5.3, WordPress 6.2 and 7.1.4, and MySQL 8.4.13: 708 checks and 40 independent concurrency race pairs. Default and experimental Plugin Check 2.1.0 runs passed on WordPress 7.1.4 under both PHP versions. WPCS, PHPCompatibilityWP, and JavaScript syntax checks passed. An actual switch from the prior 1.0.1 ZIP to the renamed ZIP preserved a test post, settings, and a history record on PHP 7.4, WordPress 6.2, and MySQL 8.4; [upgrade output](results/rename-review/upgrade.txt). Browser accessibility audits in the [earlier review](final-review.md) were not repeated for this name-only release.

Version 1.0.2 was uploaded to the pending WordPress.org review, and a reply requesting the proposed slug was sent in the existing review thread. The new slug remains subject to the review team's action. See [submission notes](wordpress-submission.md).
