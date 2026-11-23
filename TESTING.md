# Testing

Use a **disposable** WordPress installation. The integration suite deletes posts/pages and plugin analysis, exercises uninstall, then reinstalls the schema. Benchmark fixtures remain in the test site. Never run these scripts against a production site or valuable content.

## Static checks and packaging

```sh
composer install
composer lint
composer compatibility
node --check admin/js/admin.js
find includes -name '*.php' -print0 | xargs -0 -n1 php -l
php -l kreativ-link-audit-suggestions.php
php -l uninstall.php
python3 tools/build.py
```

Composer contains development tools only. `composer compatibility` checks syntax/API compatibility with PHP 7.4+; it does not execute PHP 7.4.

## Native MySQL and PHP runtime matrix

`tools/native-matrix.py` provisions its own private MySQL instance and separate disposable databases. It uses real PHP 7.4/current binaries, tests the source directory or an installed ZIP, and stops the MySQL and HTTP processes it owns on exit. It never uses an existing database service. Fixture directories remain in a private `/tmp/kilm-native-*` directory for diagnosis; their location is recorded in the summary.

On macOS, test dependencies can be installed without changing the linked PHP runtime:

```sh
HOMEBREW_NO_AUTO_UPDATE=1 HOMEBREW_NO_INSTALL_CLEANUP=1 \
brew install mysql@8.4 shivammathur/php/php@7.4
```

Use the official WP-CLI PHAR and WordPress release archives. Pass their local paths, then run:

```sh
python3 tools/build.py
KREATIV_ILM_TEST_SITE=1 python3 tools/native-matrix.py \
  --mysql-bin /opt/homebrew/opt/mysql@8.4/bin \
  --php74 /opt/homebrew/opt/php@7.4/bin/php \
  --php-current /opt/homebrew/opt/php/bin/php \
  --wp-cli /tmp/kilm-wp-cli.phar \
  --wp62 /tmp/kilm-wordpress62.tar.gz \
  --wp-current /tmp/kilm-wordpress.tar.gz \
  --plugin-zip dist/kreativ-link-audit-suggestions-1.0.2.zip \
  --cleanup-sites \
  --results docs/results/final-review/native-packaged
```

The server accepts only a private Unix socket, with MySQL X/network listeners disabled. WordPress connects using a generated `caching_sha2_password` account granted access only to the fixture schemas. Credentials remain in the private fixture configurations, not the saved test logs. Adapt binary paths on other POSIX systems. `--cleanup-sites` removes each completed site and its database after preserving results, reducing temporary disk use. Pass `--plugin-check /absolute/path/to/plugin-check` to run the installed local checker's default and experimental suites on current WordPress under both PHP runtimes.

Add `--load 1000` or `--load 10000` to benchmark a separate empty PHP 7.4 site. The four runtime combinations each execute the integration, security review, HTTP, two-process concurrency, native failure-injection, forced-termination recovery, and multisite suites. The summary records versions, authentication, exit failures, and fixture locations. A nonzero exit is a failed matrix.

`tests/mysql-transactions.php` exercises strict SQL modes, nontransactional posts/history refusal, and rollback when BEGIN, row locking, journal update, or COMMIT fails. `tests/mysql-crash.py` kills PHP workers during insertion, undo, and scan checkpointing, then verifies recovery through fresh database connections. Both require disposable native MySQL fixtures and the explicit test-site flag.

## WordPress integration

Install WordPress with native MySQL/MariaDB, or use the official [SQLite Database Integration](https://wordpress.org/plugins/sqlite-database-integration/) drop-in for a local alternative. Install and activate this plugin. WP-CLI is required for the scripts below. Set `WP_PATH` to the disposable installation and run from the repository root:

```sh
KREATIV_ILM_TEST_SITE=1 wp --path="$WP_PATH" eval-file tests/integration.php
```

The suite covers empty and ten-post installations, counts and self-links, URL boundaries and encodings, supported/unsupported structures, meaningful suggestions, precise byte locations, unchanged previews, idempotent insertion, undo after later/conflicting edits, stale previews, save-filter rollback, changed permalinks, incremental repair, permissions, CSV cell injection, expiring leases, scan transitions, reports, activation/deactivation, and both uninstall policies.

Race two independent, cache-primed PHP processes ten times to catch option-cache and lease acquisition races:

```sh
KREATIV_ILM_TEST_SITE=1 WP_PATH="$WP_PATH" python3 tests/concurrency.py
```

If WP-CLI is a downloaded PHAR, set `KREATIV_ILM_WP_CLI="php /absolute/path/wp-cli.phar"`. The concurrency runner cancels/restarts analysis jobs; use only a disposable site.

For multisite, network-activate the plugin on a disposable network and run:

```sh
KREATIV_ILM_TEST_SITE=1 wp --path="$WP_PATH" eval-file tests/multisite.php
```

This creates a secondary fixture site and exercises separate tables/settings, an independent scan, site switching, and per-site uninstall preferences.

Run the same suite on WordPress 6.2 and the current stable release, with PHP 7.4 and current supported PHP versions, against native transactional MySQL. Retain command exit codes and output. Tests executed in this workspace are recorded separately in `docs/test-results.md`.

## HTTP checks

Serve the disposable site on a loopback URL and set its WordPress home/site URL accordingly. Create a subscriber named `kilm-subscriber`. The standard-library Python runner logs in to that site and checks real endpoints and CSV downloads:

```sh
KREATIV_ILM_BASE_URL=http://127.0.0.1:8765 \
KREATIV_ILM_ADMIN_PASSWORD="$TEST_ADMIN_PASSWORD" \
KREATIV_ILM_SUBSCRIBER_PASSWORD="$TEST_SUBSCRIBER_PASSWORD" \
python3 tests/http-smoke.py
```

Optional environment variables select different admin/subscriber usernames. Subscriber tests are explicitly skipped if subscriber credentials are omitted. No credentials are written to repository files.

## Security and browser accessibility review

`tests/review-security.php` exercises malformed text, HTML-reference boundaries, overlapping phrases, Unicode previews, user-bound operations, source-editing permissions, changed publication/builder state, and failed database setup. Run it on a disposable site after the integration suite:

```sh
KREATIV_ILM_TEST_SITE=1 wp --path="$WP_PATH" eval-file tests/review-security.php
```

The browser runner uses Playwright and axe-core as development tools only. Seed its disposable fixture site, then supply the administrator password through the environment. Set `KREATIV_ILM_BROWSER` to a local Chrome/Chromium executable, or install Playwright's Chromium for development. The runner performs real confirmed insertion and undo operations, starts/pauses/cancels scans, and replaces older review fixtures when reseeded.

```sh
npm ci --ignore-scripts
wp --path="$WP_PATH" config set DISABLE_WP_CRON true --raw
KREATIV_ILM_TEST_SITE=1 wp --path="$WP_PATH" eval-file tests/review-fixtures.php > /tmp/kilm-browser-fixtures.json
KREATIV_ILM_TEST_SITE=1 \
KREATIV_ILM_BASE_URL=http://127.0.0.1:8765 \
KREATIV_ILM_ADMIN_PASSWORD="$DISPOSABLE_ADMIN_PASSWORD" \
KREATIV_ILM_FIXTURES_JSON=/tmp/kilm-browser-fixtures.json \
npm run test:browser
```

Results are written to `docs/results/final-review/browser.json` by default; override `KREATIV_ILM_BROWSER_RESULTS` to preserve a separate run. Coverage includes all seven admin pages at desktop, 390px, and 320px, plus report details, empty/paginated states, preview dialogs, escaped errors, keyboard focus, live announcements, insertion, undo, and background completion. Axe findings are scoped to the plugin UI. Automated results do not establish formal WCAG conformance or replace testing with assistive technology and other browsers.

## Load tests

Start with an otherwise empty disposable site for exact-size measurements. Set permalinks as desired; fixture links are generated using WordPress APIs. Run each size in its own empty installation, or use `KREATIV_ILM_REUSE_FIXTURES=1` to measure another complete refresh of an existing fixture site:

```sh
KREATIV_ILM_TEST_SITE=1 KREATIV_ILM_FIXTURES=1000 \
wp --path="$WP_PATH" eval-file tools/benchmark.php

KREATIV_ILM_TEST_SITE=1 KREATIV_ILM_FIXTURES=10000 \
wp --path="$WP_PATH" eval-file tools/benchmark.php

KREATIV_ILM_TEST_SITE=1 KREATIV_ILM_REUSE_FIXTURES=1 \
wp --path="$WP_PATH" eval-file tools/benchmark.php
```

Fixtures distribute posts across 20 design topics, use Gutenberg paragraphs, and include real links to earlier posts. Every tenth post omits its outgoing link, yielding 1,000 orphaned posts and 9,000 non-self links in an otherwise empty 10,000-post fixture site. Candidate generation creates matching contextual suggestions. The runner prints fixture time, scan/phase timings, batch count, worst batch duration, process peak memory, and orphan-report latency.

The runner executes separate bounded batches inside one CLI process, flushing runtime object caches between batches. Its peak memory includes that process's fixture/setup work and is not a measurement of independent PHP-FPM requests. Test actual HTTP batch latency, process memory, cron throughput, long articles, unusual plugins, and concurrent editors separately on representative hosting.

## WordPress Plugin Check

Run against a clean installation of the generated ZIP so development files are not mistaken for distributed plugin files:

```sh
wp --path="$WP_PATH" plugin install plugin-check --activate
wp --path="$WP_PATH" plugin check kreativ-link-audit-suggestions
```

Keep all findings and their resolutions. Suppressions in source are limited to reviewed direct queries against dedicated tables, prepared SQL fragments/trusted identifiers, native DOM property names, read-only report filters, and HTTP output streams. No ignore-warning/error CLI switches are required for the release check.

## Manual acceptance before production release

* Check representative site content and installed third-party plugins; the fixture matrix already covers native InnoDB, activation, scanning, edits, rollback, exports, uninstall, and site-local multisite behavior.
* Verify keyboard-only controls, dialog focus, status announcements, narrow screens, and the WordPress admin color schemes with assistive technology.
* Check blocks in the actual Gutenberg editor for validation issues; test supported Classic Editor markup and revisions with other installed editorial plugins.
* Assess database-server failover and connection-loss behavior when relevant to the hosting setup. The native suite covers concurrent processes and selected SIGKILL timings, not every infrastructure failure.
* Review suggestions with domain experts and extend stop words for the site's languages.
