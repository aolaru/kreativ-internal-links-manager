# WordPress.org submission

On 2026-11-07, **Kreativ Internal Link Manager 1.0.1 was submitted** under the slug `kreativ-internal-link-manager`; WordPress.org's automated scan passed and its status was Awaiting Review. On 2026-11-11, the Plugins Team pended that submission and flagged its name and potential trademark ownership. This supersedes the older account-blocked status below.

The updated name is **Kreativ Link Audit and Editorial Suggestions**, with proposed slug `kreativ-link-audit-suggestions`. The owner has confirmed that Kreativ is their brand. Version 1.0.2 was uploaded to the existing pending submission on November 12, 2026 (Bucharest time), and a reply requesting the new slug was sent in the existing review thread. WordPress.org still displayed the original assigned slug immediately after upload; the new slug awaits the review team's action. The earlier `kreativ` contributor credit remains unchanged; adding `anolaru` is optional.

Reply sent after upload:

> Thank you for the review. Kreativ is my brand. Please reserve the slug `kreativ-link-audit-suggestions` for the updated plugin, Kreativ Link Audit and Editorial Suggestions. The updated package has been uploaded for your review.

## Earlier submission attempt — historical record

Checked on 2026-10-30 at https://wordpress.org/plugins/developers/add/ while signed in as `anolaru`.

**Status: not submitted.** WordPress.org does not expose a new-plugin upload form for this account while its existing first-review submission is pending. The page says to wait for that plugin to be reviewed and approved before submitting another.

The pending submission is **Kreativ Smart Related Posts**, submitted 2026-10-29, status **Awaiting Review**. Its update-upload control belongs to that separate plugin and was not used.

The verified Internal Link Manager ZIP remains unchanged:

* File: [kreativ-internal-link-manager-1.0.1.zip](../dist/kreativ-internal-link-manager-1.0.1.zip).
* SHA-256: `646da5a635c78c2494a579357802e24d1505ec00e2888cf546fc86b7456e2b5a`.
* Review evidence: [final-review.md](final-review.md).

![WordPress.org account submission restriction](results/final-review/wordpress-submission-blocker.jpg)

## When the new-plugin form becomes available

Use the existing signed-in account and upload the verified ZIP as a new **Kreativ Internal Link Manager** submission. Confirm the proposed slug `kreativ-internal-link-manager` and the account/contact details displayed by WordPress.org. The packaged readme currently credits `kreativ`; confirm that it is an intended contributor account rather than assuming it is the submitting account `anolaru`.

Suggested reviewer notes:

> Kreativ Internal Link Manager 1.0.1 audits stored internal content links and offers local, deterministic suggestions. Scans do not change content. Insertion requires an administrator preview and confirmation, source-editing permission, and a valid nonce; precise undo preserves later edits elsewhere. No external service, account, telemetry, or paid upgrade is required. History storage and opt-in uninstall data removal are disclosed in the readme. Default and experimental Plugin Check suites reported no findings. The release passed native MySQL 8.4.13 tests on PHP 7.4.33/8.5.3 and WordPress 6.2/7.1.4, plus automated accessibility and keyboard regressions.

Do not claim submission success until WordPress.org displays a confirmation for this specific plugin. No alternate-account workaround or replacement of the pending plugin was attempted.
