# T0.6 hosting spike and checklist

This task adds diagnostics, not production storage, financial receipts or cron configuration.
WordPress 7.0+ is required and integration/activation CI is pinned to 7.1.4. Production runs
PHP 8.3 and MySQL 5.7.44 (Percona build on Bluehost). The seven backend cells cover PHP
8.1/8.3/8.5 against MySQL 8.0/MariaDB 10.6, plus PHP 8.3 × the pinned mysql:5.7.44 image.
Every cell runs all PHP suites, integration/API tests, slim packaging and activation/PDF smoke.

## System Health

Open **Rental Manager → System Health** as a WordPress System Admin (`manage_options`).
Owners, managers and renters have the `rm_client` WordPress role with `read` only and cannot
access this screen. The callback checks capability again. GET only displays a form.
**Run checks** requires a nonce-protected POST because diagnostics write disposable canaries.
No public REST endpoint is registered. Two rows show the escaped web-server
software reported by PHP and the WordPress version, including on passive GET. The server row is
informational (a proxy may hide the actual server); WordPress passes only at version 7.0 or later.

The twelve results check PHP >= 8.1, sodium, mbstring, zip (data export), GD **or** Imagick, PHP memory >= 256 MB
(unlimited `-1` also passes), `DISABLE_WP_CRON === true`, MySQL >= 5.7.44 / MariaDB >= 10.6,
default InnoDB, real foreign-key rejection, actual rollback, private-file HTTP protection and
an executed Action Scheduler canary. MariaDB's `5.5.5-` compatibility prefix is handled.

MySQL 5.7 has an additional **Warning**, not a failed compatibility check: upstream maintenance
has ended. The version check still fails below 5.7.44. Percona suffixes such as `5.7.44-48-log`
are accepted; the EOL row is absent on MySQL 8 and supported MariaDB. This does not claim that
an Oracle MySQL CI image verifies every Percona/Bluehost configuration detail.

All project-created tables (including disposable health and harness tables) explicitly use
InnoDB/utf8mb4 with **utf8mb4_unicode_520_ci**; the test database/configuration selects the same
collation. The Phase 1 migration DDL helper
must use that same default when it is implemented; no migration runner is introduced by T0.9.
Do not use `utf8mb4_0900_*` or the other SQL features forbidden in AGENTS.md. The static SQL gate
runs with `composer test:arch`; JSON columns, generated columns, ascending indexes and normal
`ORDER BY ... DESC` remain supported. Real-host diagnostics remain a human step below.

Upstream context: [MySQL 5.7.44 release notes](https://dev.mysql.com/doc/relnotes/mysql/5.7/en/news-5-7-44.html).
Controls/results have English/Arabic translations; SQL errors, credentials and absolute paths
are not displayed.

The DB probe uses an independent connection with the existing WordPress DB configuration.
It creates random `*_rm_health_*` scratch tables (InnoDB/utf8mb4), requires an invalid FK insert
to fail with error 1452, inserts/reads/rolls back a row, and drops its tables in finally cleanup.
It does not change the tenant schema or commit the caller's transaction. CREATE/DROP permissions
are required; cleanup failure makes the probe fail. A forcibly terminated PHP process may need
an administrator to inspect leftover scratch tables; never delete business tables.

The private-storage canary uses the real storage (T3.4). It writes a random marker through
`PrivateLocalStorage` into the reserved all-zero account folder, reads it back, and removes it.
When the storage lives in the uploads fallback, it also fetches the marker by its URL and requires
403/404 without marker leakage, after a public control file in the uploads folder returned HTTP 200
with exactly its marker. HTTP requests have a five-second timeout, no redirects/cookies, and normal
TLS verification. Network errors, blocked public controls, redirects/login responses, exposed
markers and cleanup failures do not pass. A root outside the web root has no URL, so it passes once
the write/read/delete round trip works, with the detail "Outside the web root".
Nginx does not enforce `.htaccess`: an exposed marker is a hosting failure; set `RM_STORAGE_PATH`.

The scheduler probe queues only `rm_health_canary` in `rm-health`, with a random token and no
tenant/business payload. **Pending** is not success. Run checks again after the normal runner
can execute it (within two minutes). Only its callback acknowledgement passes. After two minutes
it fails and cancels only that pending canary; transients expire in five minutes for a fresh attempt.
The page never forces the shared queue to run or changes cron settings. This proves queue execution,
not external cron configuration: the async runner can also execute the canary. This control-plane
diagnostic is separate from tenant jobs/context; the reversible decision is in QUESTIONS.md.

## Speed on shared hosting

The app's script, styles and fonts are sent compressed and kept by the browser where the server is Apache or LiteSpeed,
through `build/.htaccess` and `assets/fonts/.htaccess`; both only use directives WordPress's own `.htaccess` already
needs (`FileInfo`). Built files carry a hash of their content in their name, so an update is never hidden by an old
copy: `/app/*` itself is never cached and names the new files. On Nginx, compress `application/javascript`, `text/css`
and `font/ttf`, and send `Cache-Control: public, max-age=31536000, immutable` for `build/assets/`.

To check a site, open the app twice with the browser's Network tab open: the second time the script should come from
the browser's own cache, and the first time its transferred size should be about a third of its full size.

## PDF spike

On real hosting, use **Download sample PDF** on System Health. This works with the runtime
plugin release and requires no SSH, Node or copy of `bin/`. The separate POST action checks
`manage_options` and its own nonce. It uses only the Strauss-prefixed mPDF loaded by the plugin,
renders the same synthetic `PdfSample` HTML and streams `rental-manager-sample.pdf` as an attachment
with `application/pdf`, `no-store` and `nosniff`. A random workspace under the uploads base is
removed after rendering, including font caches; no PDF is stored at a public URL. Errors show
a translated message without exception details. This button does not run the other health probes.
The rendering-only error handler consumes E_DEPRECATED/E_USER_DEPRECATED so dependency notices on
PHP 8.4/8.5 cannot corrupt or fail the PDF. Real warnings still become exceptions and a safe error.
The prior handler is always restored; runtime/global error_reporting and PHPUnit warning policy
are not relaxed. The mPDF factory is injected only for tests of these rendering conditions.

For development and CI, keep the CLI spike in the full repository checkout:

```sh
php bin/spike-pdf.php
```

This CLI-only script creates `tests/artifacts/receipt-sample.pdf` and a font-cache workspace in
the ignored artifact directory. It does not boot WordPress, connect to the DB or use real data.
The synthetic sample includes Arabic RTL, bundled IBM Plex Sans Arabic Regular/Bold, mixed-direction reference/date,
Arabic-Indic amounts and the not-a-tax-invoice disclaimer. There are no remote image/font resources.

T0.8 uses only `assets/fonts/IBMPlexSansArabic-{Regular,Bold}.ttf`, with its SIL OFL license.
OpenType layout is enabled (`useOTL = 0xFF`) and kashida is off. Automatic font switching and
CJK/substitution fallbacks are disabled: Arabic and Latin share Plex. The local rendered sample
was visually inspected for connected Arabic, bold headings, Latin references and Arabic-Indic
digits; Noto Naskh Arabic fallback was unnecessary (see QUESTIONS.md).

`bin/package.sh` strips mPDF's `ttfonts/`, core-font metrics, collation tables, CJK font data,
non-Arabic line-break dictionaries and unused language font CSS from the staged release only.
It also drops `mpdf/qrcode`'s own tests and keeps only its level M tables up to version 10, enough for
receipt links of up to 213 bytes (T12.5); `bin/check-package.php` checks that exact list.
CI renders the sample again from that slim package and exercises the authenticated System
Health PDF response after clean WordPress activation. [AHMED] must still repeat the PDF download
and visual shaping check on the real hosting; these tests do not establish its configuration.

Linux CI generates the PDF with the Strauss-prefixed loader in each existing backend cell.
Native Windows development may use the unprefixed Composer loader and prints that limitation;
the plugin bootstrap never uses that fallback. This is not the future production receipt renderer.

The health image check permits GD or Imagick. The locked mPDF library still requires GD:
an Imagick-only health pass does not promise PDF dependency installation without GD.
No Composer platform requirement is ignored or removed.

## [AHMED] real-hosting steps — not performed by the coding agent

1. Run System Health on the real hosting as System Admin. Record every result and rerun to
   observe the scheduler acknowledgement. Verify the host's external cron really invokes the
   WordPress/Action Scheduler runner when WP-Cron is disabled; the agent does not configure it.
2. Click **Download sample PDF** on System Health on the real hosting. Open it and confirm connected Arabic
   shaping, RTL layout, names, mixed Latin/date text, digits, table alignment and disclaimer.
   Record the hosting PDF/extension outcome separately from local/CI results.
3. Record the web-server software and WordPress informational rows, then confirm **Apache vs Nginx**,
   including any proxy, from the hosting configuration. Record private
   canary exposure or loopback failures and the required host action.
4. If the site sits behind a proxy or CDN (for example Cloudflare), have the host pass the visitor's real
   address to PHP as `REMOTE_ADDR` (Cloudflare's "restore original visitor IP" setting, or the web server's
   real-IP module). Otherwise every visitor shares the proxy's address, and one sign-in lockout for an address
   (100 failures in 15 minutes) would lock everyone out.
5. Configure outgoing mail (an SMTP plugin or the host's mail service) so `wp_mail` delivers.
   Payment report emails retry up to five times and then stop; check the outbox dead rows if
   renters report missing emails.

Record results here or on issue #1. These human checks are pending; no real-hosting compatibility,
private-file security or production Arabic-rendering claim is made before them.

## Scheduled jobs (T8.3)

Background work runs through the bundled Action Scheduler, which WordPress starts from WP-Cron:

- `rm_dispatch_outbox` every minute delivers outbox events (notifications, emails).
- `rm_run_daily_jobs` every 15 minutes runs each account's daily jobs once per account-local day: late fees,
  rent reminders (due in 3 days, due today, first overdue day) with the owner's overdue digest, contract
  reminders (60 and 30 days before the end, and the day after it), and deleting delivered outbox events older
  than 90 days. At most 25 accounts do work per tick; the rest follow on the next ticks. A job that fails is
  retried on the next tick, and every job is safe to run twice.
- `rm_purge_stale_documents` every hour deletes uploads never attached after 24 hours.

WP-Cron only runs when someone visits the site, so on real hosting set `define('DISABLE_WP_CRON', true);` in
`wp-config.php` and add a server cron that runs every minute, for example
`* * * * * cd /path/to/wordpress && wp cron event run --due-now --quiet` (or
`wp action-scheduler run --group=rental-manager`). Without it, reminders and late fees wait for visits. This is
an [AHMED] step; the agent does not configure the server.

`wp rm activity:rebuild` rebuilds every active account's unit, renter and contract timelines from the outbox
events still kept (`--account=<id>` for one account). It is safe to run any time, for example after a restore.

## Automated validation

`composer check` covers threshold/version cases, storage status/marker/transport/cleanup cases,
PDF sample HTML, architecture, PHPStan, PHPCS and lint. Integration tests cover real DB cleanup
and transaction isolation, permission/nonce/POST checks for PDF download, valid PDF body/headers,
temporary-workspace cleanup, escaped informational rows, scheduler execution and timeout. PHPStan has
a 1 GB analysis-only budget for the mPDF API; runtime settings and the hosting threshold stay unchanged.
Existing frontend gates, build freshness, browser tests and release/activation smoke are preserved.

References: [Action Scheduler](https://actionscheduler.org/) and
[mPDF font selection](https://mpdf.github.io/fonts-languages/automatic-font-selection.html).

## Field encryption key (T3.3)

Renter id numbers are encrypted. Set the key in `wp-config.php` so it lives outside the database:

```php
define('RM_ENCRYPTION_KEY', 'base64:...'); // php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Without the constant the plugin creates one random key on first use and keeps it in the option `rm_field_key`
(not autoloaded). That works, but a database copy then holds both the key and the data. Adding the constant later
is safe: new values use it, and the stored key keeps opening the older ones. Keep a copy of the constant with your
backups; without the key that sealed a value, that id number cannot be read again (its last four digits stay).
See `docs/OPERATIONS.md` for backups, restores and `wp rm restore:verify`.


## Private storage (T3.4)

Uploaded files never live in a public folder by name. `Kernel\Storage\PrivateLocalStorage` keeps them in one
folder per account, named by the account's public id, under random 32-hex names without an extension, and
writes each file to a temporary name first and renames it, so a reader never sees half a file. Folders are
created `0750`, files `0640`. Every folder gets an `.htaccess` that denies web access and an `index.php` that
answers 404, so Apache refuses the files and no server lists a folder.

Where the root is:

1. `RM_STORAGE_PATH` in `wp-config.php`, when it is an absolute path outside the web root (`ABSPATH`,
   `WP_CONTENT_DIR` and the server's document root, with `..` and links resolved). This is the recommended
   setup, and the only safe one on Nginx. Example: `define('RM_STORAGE_PATH', '/home/site/rm-private');`.
   The PHP user must be able to create it.
2. Otherwise `wp-content/uploads/rm-private-<random>/`. The random part is made once and kept in the
   non-autoloaded option `rm_storage_dir`. A `RM_STORAGE_PATH` inside the web root is ignored, and the health
   page says so.

Moving the root later means moving the folder with it; stored keys are relative to the root. Back up the
storage root together with the database. [AHMED] On the production server, set `RM_STORAGE_PATH` to a folder
outside `public_html` before documents are uploaded.
