# Operations: backup and restore

PLAN T11.3. This runbook is for whoever runs the production server. Steps marked **[AHMED]** are done on the
server by a person; the plugin never runs them itself.

## What a backup must hold

A restore works only when these four come back together, from the same moment:

| Part | Where it lives | Why it matters |
| --- | --- | --- |
| The WordPress database | every table with the site's prefix, not only `wp_rm_*` | Users and their passwords live in `wp_users`/`wp_usermeta`; the stored key, storage folder name and schema version live in `wp_options` |
| The private storage folder | `RM_STORAGE_PATH`, or `wp-content/uploads/rm-private-<random>/` when that constant is not set | Every uploaded document, ID image and receipt PDF. The database only keeps each file's key, size and checksum |
| `wp-config.php` constants | `RM_ENCRYPTION_KEY`, `RM_STORAGE_PATH`, `DISABLE_WP_CRON` | Without the key that sealed a renter's national id, that id cannot be read again |
| The plugin version | `rental-manager.php` header | Restore onto the same version, then upgrade; the migrations only run forward |

The database and the storage folder must be copied in the same window. A document uploaded between the two copies
has a row without a file (or a file without a row), and `wp rm restore:verify` will name it.

## Encryption key handling

- Generate the key once: `php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"` and set
  `define('RM_ENCRYPTION_KEY', 'base64:…');` in `wp-config.php` **[AHMED]**.
- Keep a copy of the key **outside** the backups, in a password manager or an offline note that at least two
  people can reach. A backup that holds both the data and its key protects nothing if the backup leaks.
- Never put the key in the database, a ticket, an email or a chat. The plugin never shows it or logs it.
- Without the constant the plugin keeps a random key in the option `rm_field_key`. Then a database backup carries
  its own key. That works, but it is weaker; System Health and `restore:verify` say so.
- Adding the constant later is safe: new values are sealed with it and the stored key still opens older ones.
  Keep `rm_field_key` in the database until every older value has been re-saved; removing it makes those ids
  unreadable.
- Losing the key cannot be undone. The last four digits of each id stay readable; the full number has to be
  collected again from the renter.

## Taking a backup [AHMED]

Daily, plus before every plugin upgrade. Keep 7 daily, 4 weekly and 3 monthly copies, at least one off the server.

```bash
# 1. Database: a consistent snapshot without locking the site.
mysqldump --single-transaction --quick --routines --triggers --default-character-set=utf8mb4 \
  -u <user> -p <database> | gzip > rm-db-$(date -u +%Y%m%dT%H%MZ).sql.gz

# 2. Private storage, right after the dump.
tar -czf rm-files-$(date -u +%Y%m%dT%H%MZ).tar.gz -C "$(dirname <storage root>)" "$(basename <storage root>)"

# 3. Encrypt both before they leave the server, with a passphrase kept apart from RM_ENCRYPTION_KEY.
gpg --symmetric --cipher-algo AES256 rm-db-*.sql.gz rm-files-*.tar.gz
```

Shared hosts often offer this as a control-panel backup; that is fine as long as it includes the whole database
and the storage folder, which may sit outside the web root and outside the panel's default selection.

## Restoring [AHMED]

1. Put the site in maintenance mode (or stop the web server) so nobody writes while restoring.
2. Install the same plugin version the backup was taken with.
3. Make sure `wp-config.php` has the same `RM_ENCRYPTION_KEY` and `RM_STORAGE_PATH` as before.
4. Restore the database: `gunzip < rm-db-….sql.gz | mysql -u <user> -p <database>`.
5. Restore the storage folder to the same path, owned by the web server user, not readable by others
   (`chmod -R u=rwX,go= <storage root>`).
6. Run the check:

   ```bash
   wp rm restore:verify
   ```

   It reads only. It checks that the schema matches the plugin, that a key is configured, that the storage root
   exists, and then for every account that each document's file is there with the recorded size and SHA-256
   checksum, and that each sealed renter id still opens. It exits with an error and names each failing record
   (by public id, never by secret or path) when anything is off. `--account=<id>` checks one account.
7. Open **Rental Manager → System Health** and run the checks; every line should pass.
8. Leave maintenance mode. Then upgrade the plugin if needed; migrations run on the next admin page load.

### When the check fails

| Finding | Usual cause | What to do |
| --- | --- | --- |
| Database schema differs from the plugin | Plugin version and backup do not match | Install the backup's version, re-check, then upgrade |
| No field encryption key | `RM_ENCRYPTION_KEY` missing and `wp_options` not restored | Put the saved key back in `wp-config.php` |
| A renter id number cannot be opened | The restored data was sealed with a key this site does not have | Find the right key; if it is lost, re-collect those ids |
| A document file is missing or differs | Storage folder older or newer than the database dump | Restore the storage copy from the same time; otherwise re-upload the named documents |

## Restore drill [AHMED]

Once before the beta and then every quarter: restore the newest backup onto a separate staging site, run
`wp rm restore:verify` and System Health, sign in as an owner and open one receipt PDF and one uploaded document.
Write down the date and how long the restore took.

## Automated test

`tests/Api/RestoreVerifyTest.php` seeds an account with a sealed id number and two stored documents, and asserts
that the check passes on a whole site, names a missing file and a file whose checksum differs, names a value sealed
with a key the site no longer has without printing any part of the id, and reads only the account it is given.

## Error log (T11.4)

Every REST request that answers 5xx, and every PHP warning, notice, deprecation or fatal error raised in the
plugin's own files, is written to the table `rm_error_log` with the request id the client saw (the same id is in
the error body and the `X-Request-Id` header). Errors from WordPress core or other plugins are not recorded, and
errors silenced with `@` are skipped. A request writes at most 20 entries, messages are cut to 1,000 characters,
file paths are kept relative to the plugin folder, and entries older than 30 days are dropped as new ones arrive.
The line also still goes to PHP's own error log.

**Rental Manager → System Health** lists the newest 50 entries under *Recent errors*. When a user reports an error,
ask for the request id shown in the app and find it there. The page also shows, on every visit:

| Check | Passes when |
| --- | --- |
| Site addresses use HTTPS | Both the home and site URLs start with `https://` |
| Encryption key set in wp-config.php | `RM_ENCRYPTION_KEY` is defined (a warning when the key lives in the database) |
| Background events are delivered | No pending event is more than 15 minutes past due |
| Daily jobs ran in the last 26 hours | At least one daily job finished in that window |
| No server errors in the last 24 hours | The error log has no entry from the last day |

## Purging an account (T11.5) [AHMED]

When an owner asks for their account and its data to be erased, a site administrator removes it with WP-CLI:

1. Suspend or close the account on **Rental Manager → Accounts**. An active account is refused, and so is one that
   stopped less than 30 days ago (counted from its last suspension in the audit log). The suspended screen tells the
   owner that the data may be deleted after 30 days and shows the data export right below, so they can take their
   records out first; keeping the landlord's books is the owner's duty, not the platform's.
2. Take a backup first, as for an upgrade. A purge cannot be undone except by restoring that backup.
3. Run, as an administrator:

   ```
   wp rm account:purge <account public id> --confirm=<account public id> --reason="Owner asked for erasure, ticket 123" --user=<admin login>
   ```

The command removes every `rm_*` row of the account (found by the `account_id` column, so new tables are covered),
the account's folder of stored files, and every WordPress user who had only the `rm_client` role and no other
account. Users with another account or any other role keep their WordPress login. The account row goes last, so a
purge that stops halfway can be run again. The account's own audit log goes with it; the purge itself is kept in
`rm_account_purges` (who, when, why, and how many rows of each table went).

Rows are removed from the live database only. Backups taken before the purge still hold the account until they age
out under the retention in "Taking a backup". The 30-day wait and the export are Ahmed's answer to the retention
question in docs/QUESTIONS.md (T11.5); his lawyer still confirms it. The platform takes no payments yet, so it has no
billing records of its own to keep; once it does, those records must stay out of the purge.

## Building a release (T11.7)

```
bin/build-release.sh [output directory, default dist/release]
```

The script builds from the last commit, never from local changes, in a temporary copy. It runs `composer install`
(Strauss prefixes the runtime libraries into `vendor-prefixed/`), then `composer install --no-dev`, rebuilds the
frontend and stops if the committed `build/` differs from that build, and assembles the plugin with
`bin/package.sh`, which copies only the runtime files and checks the size and fonts. It then refuses a ZIP that holds
tests, frontend sources, tools or Composer files, and writes `rental-manager-<version>.zip` with a `.sha256` file
next to it. It needs git, PHP with Composer, Node 24 with npm, zip and unzip.

CI builds the release this way in the E2E job and runs the journeys against the unpacked ZIP. The "Package plugin"
workflow (Actions → Package plugin → Run workflow) builds the same ZIP for download. Before uploading a new version
to a site, take a backup as in "Taking a backup".
