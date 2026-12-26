# Security checklist

Pass of T11.1 against the AGENTS.md rules (multi-tenancy, authorization, money, database, REST, security) and the
DOMAIN.md rules on audit, documents and sign-in. Each line says where the rule is enforced and which test holds it.
Re-run this pass before every release. An external review and penetration test is still owed: `[AHMED]`.

## Multi-tenancy

- [x] Every tenant query carries `account_id` from `AccountContext`; `TenantQuery` refuses `rm_*` SQL without it.
  Tests: `Unit/TenancyTest`, `Integration/TenantRepositoryTest`, `Architecture/BoundaryInspectorTest`.
- [x] `account_id` in a body or query string is rejected (`Kernel\Http\Router::mentionsAccountId`). Test: `Api/RouterTest`.
- [x] Another account's resource, and a renter's resource outside `RenterScope`, answer 404 for every route with a
  path id. Test: `Api/IsolationMatrixTest` with `tests/Support/Isolation/Fixtures`.
- [x] Cross-account reads live only in `Platform\...\CrossAccount` and `Reporting` (read-only, account-scoped).
  Test: `Architecture/DeptracPolicyTest`.
- [x] Jobs and outbox handlers build `AccountContext` from the payload's `account_id`. Tests: `Integration/OutboxTest`,
  `Api/DailyJobsTest`.

## Authorization

- [x] Access mode, role permission, resource policy and entitlement run in that order on every non-public route.
  Tests: `Unit/AuthorizationTest`, `Api/AccessModeTest`, `Unit/EntitlementResolverTest`.
- [x] Every route declares a permission or `public: true`. Test: `Api/RouteCoverageTest`.
- [x] Each endpoint has a permission-denied case in its API test.
- [x] Removing a membership ends the user's sessions when no membership is left.
  Test: `Integration/WordPressHardeningTest`.
- [x] Support access needs the owner's grant, expires, and every admin action is audited with the admin and the
  account. Test: `Api/SupportAccessTest`.

## Sign-in and sessions

- [x] Every sign-in failure is the same 401 `invalid_credentials`, so nobody learns which logins exist.
  Test: `Api/InvitationsTest`.
- [x] `/auth/login` and `/invitations/accept` are limited to 10 requests a minute per address (`RateLimit`).
- [x] **Fixed in T11.1:** wrong passwords are now limited on WordPress's `authenticate` filter, so `wp-login.php`
  no longer bypasses the app's limit. Five failures for one login (email, mobile in any form, or user name) or
  a hundred from one address in 15 minutes lock sign-in until the window ends, even with the right password; the app
  answers 429 with `Retry-After`. A success clears the login's count (`Identity\Infrastructure\LoginThrottle`).
  The address limit was raised from twenty on 2026-12-19, because mobile networks often put many people behind
  one address. Wrong sign-in codes keep a per-login count of their own, so a login locked by wrong passwords can
  still sign in with an emailed code. The address is `REMOTE_ADDR`: behind a proxy or CDN that is the proxy's
  address, so the host must pass the visitor's real address there (docs/HOSTING.md).
  Tests: `Integration/LoginThrottleTest`, `Api/SignInThrottleTest`, `Api/SignInCodesTest`.
- [x] A forgotten password (`/auth/password`) is replaced only with an emailed code: single use, ten minutes, five
  tries, and one count of wrong tries with code sign-in, so it adds no guesses. Every refusal is the same 401, asking
  answers 202 for any email, and a mail failure is logged instead of answered, because only real logins would show it.
  The change ends all sessions and is announced by email. Test: `Api/SignInCodesTest`.
- [x] Invitation tokens are stored only as SHA-256 hashes and expire; a token never sets an existing user's
  password. Test: `Api/InvitationsTest`.
- [x] New passwords need at least 8 characters (`AcceptInvitation::MIN_PASSWORD`).
- [x] App users get no wp-admin, admin bar, core user/media/comment REST endpoints, author pages, XML-RPC or
  application passwords. Test: `Integration/WordPressHardeningTest`.
- [ ] Two-factor sign-in for platform admins: open decision in `docs/QUESTIONS.md` (plugin or built-in).

## REST and browser

- [x] Cookie auth needs `X-WP-Nonce`; the nonce refresh lives on admin-ajax, which sends no CORS headers.
- [x] State-changing financial endpoints need `Idempotency-Key`. Test: `Api/RouterTest`.
- [x] Every response carries `Cache-Control: private, no-store`; files add `nosniff` and a sandbox CSP
  (`Kernel\Http\FileResponse`).
- [x] Unexpected errors answer a generic message with a `request_id`; details go only to the server log.
  Test: `Api/RouterTest`.
- [x] **Fixed in T11.1:** the app shell (`/app/*`) now sends `X-Frame-Options: DENY`,
  `Content-Security-Policy: frame-ancestors 'none'; base-uri 'none'; object-src 'none'; form-action 'self'` and
  `Referrer-Policy: same-origin`, so the app cannot be framed and the invitation token in `/app/invite` never leaves
  the site as a Referer. Test: `Integration/AppShellTest`.
- [x] The PHP shell escapes all output and encodes the boot data with `JSON_HEX_*`; the SPA has no
  `dangerouslySetInnerHTML` and every new-tab link has `rel="noreferrer"`.

## Files and personal data

- [x] Private files never use the Media Library: `PrivateStorage` writes outside the web root when
  `RM_STORAGE_PATH` is set, else to a random-named folder, and the System Health page warns about the second.
  Tests: `Integration/PrivateStorageTest`, `Unit/PrivateLocalStorageTest`.
- [x] Uploads: extension allowlist, `finfo` magic bytes, size and pixel limits, images re-encoded (EXIF/GPS gone),
  no SVG or HTML. Test: `Api/DocumentsTest`.
- [x] PDFs render from local fonts and assets only, in a 0700 random folder that is removed afterwards.
  Test: `Integration/PdfAssetsTest`.
- [x] National ID numbers are encrypted with libsodium (`RM_ENCRYPTION_KEY`), masked in responses, and revealing
  one or downloading a sensitive document writes an audit row first. Tests: `Unit/FieldCipherTest`,
  `Api/RentersTest`, `Api/DocumentsTest`.
- [x] CSV exports (reports, statements, data export) keep formula-like text cells as text.
  Tests: `Unit/ReportDocumentTest` (added in T11.1), `Unit/StatementTest`, `Api/DataExportTest`.
- [x] Report and receipt PDFs and emails escape every field; email links go through `esc_url`.
  Tests: `Unit/ReportDocumentTest`, `Unit/ReceiptHtmlTest`.

## Database and money

- [x] All SQL uses placeholders (`%d`, `%s`, `%i`), including `IN (...)` lists; no value is concatenated.
- [x] SQL stays MySQL 5.7 compatible. Test: `Architecture/SqlCompatibilityInspectorTest`.
- [x] Financial rows are never edited or deleted; corrections are new rows. Tests: `Api/ReversalsTest`,
  `Integration/ChargeLedgerTest`.
- [x] Important actions write `rm_audit_log` in the same transaction. Test: `Integration/AuditLogTest`.

## Owed by Ahmed

- `[AHMED]` External security review and penetration test before the beta opens.
- `[AHMED]` On the server: HTTPS only, `RM_ENCRYPTION_KEY` and `RM_STORAGE_PATH` set in `wp-config.php`, and the
  System Health page green.
