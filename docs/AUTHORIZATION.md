# AUTHORIZATION.md

Every non-public action runs `Modules\Identity\Api\Authorizer::authorize($context, $permission, $write, $resource, $entitlement)`.
The gates run in the order AGENTS.md fixes:

1. **Access mode** (`Identity\Application\AccessModes`, stubbed as `full` by `FullAccessModes` until Phase 9).
   `read_only` rejects writes with 409 `account_read_only`, except `account.export`. `blocked` answers 403
   `account_blocked`, except `account.export` (PLAN T9.5) and renter reads of `receipts.view`, `charges.view` and
   `payments.view` (their statement).
2. **Permission**: `Identity\Domain\RolePermissions`, the static map of DOMAIN §2. A missing grant is 403
   `permission_denied`. Unknown roles (including `system_admin`) hold nothing. An unknown permission name throws,
   because it is a programming error. Renter grants are `Scope::Own` and require `renter_id` in the context.
3. **Resource policy**: an optional `Identity\Api\ResourcePolicy` for one loaded resource. `false` is 404, never 403.
   Renter list queries must still filter by `renter_id` themselves (RenterScope arrives with those modules).
4. **Entitlement**: an optional `Identity\Api\Entitlement`, run last, only where the action consumes a plan limit or feature.

`Role::canGrant()` encodes "cannot grant a role higher than your own"; T2.7 uses it with the self-change and
last-owner rules. `maintenance.create` splits the renter's "own view + create" maintenance cell out of
`maintenance.manage`. `notifications.view` (T8.1, not in DOMAIN §2) lets every member read, mark and set email
choices for their own notifications only; another member's notification is 404. `activity.view` (T8.4, not in
DOMAIN §2) lets owners and managers read unit, renter and contract timelines; renters have none yet.

`tests/Unit/AuthorizationTest.php` holds a hand-copied DOMAIN §2 table and checks every role × permission cell.
When DOMAIN §2 changes, change both the map and that table.

## Account resolution and `GET /me` (T2.3)

`Platform\Infrastructure\AccountResolver` is the Kernel `RouteAuthorizer`. `Platform\Application\ResolveAccount`
reads the signed-in user's active memberships through `Identity\Api\UserMemberships` (a `CrossAccount` reader
used only for the caller's own user id) and builds the `AccountContext`:

- guest: 401 `authentication_required`;
- no `X-RM-Account`: one active membership is used; several are 400 `account_required`; none is 404;
- with the header: an active membership in that account, otherwise 404 `account_not_found` (unknown, foreign,
  malformed and removed memberships look the same);
- renters get `renter_id` from their membership in the context.

The Identity gates then run with the route's permission. `GET /rental-manager/v1/me` is declared public so it
works before an account is chosen, but answers 401 to guests. It returns the user's display name and email, every
active membership with its account's public id and name, and `current` (account, role, permissions and the
account's `locale` and `currency` settings) when the header or a single membership picks an account; with several memberships
and no header `current` is null.

## Invitations and sign-in (T2.4)

- `POST /invitations` (owner, `account.users.manage`) takes `role: manager` plus `email` and/or `mobile` and
  answers 201 with the invitation and its `token`. The token is 256 random bits, shown once, stored only as a
  SHA-256 hash, single use and valid for 7 days. `GET /invitations` lists pending ones without tokens, and
  `DELETE /invitations/{id}` revokes a pending one (409 `invitation_not_pending` otherwise).
- `POST /invitations/accept` is public. A signed-in caller joins with their own login. A guest gets a new
  `rm_client` login with the invited email, or with a `u-<ulid>@users.invalid` placeholder when only a mobile
  was given; if that email or mobile already has a login, the answer is 409 `sign_in_required`. Unknown,
  used, revoked, expired and malformed tokens all answer 404 `invitation_invalid`. Existing members get 409
  `already_member` and the invitation stays pending.
- `rm_login_identifiers` maps each login's email and normalized mobile (E.164, Egyptian `01…` numbers become
  `+201…`) to its WordPress user. An `authenticate` filter lets core sign-in accept a mobile number, and
  `POST /auth/login` (public, 10 a minute) takes `identifier` and `password`, sets the auth cookie and
  returns a REST nonce tied to the new session. Every failure answers the same 401 `invalid_credentials`.
- `POST /auth/logout` (public, T2.6) ends the current WordPress session and answers 204, also for guests.
  `admin-ajax.php?action=rm_rest_nonce` hands a signed-in user a fresh REST nonce (401 for guests); the SPA
  calls it once when WordPress rejects a stale nonce with `rest_cookie_invalid_nonce`, then retries.
- Renter invitations with `renter_id` arrive in Phase 3.

## WordPress hardening (T2.5)

App users get the `rm_client` role with exactly `read`; it is recreated or narrowed back on every `init`.
Anyone without `manage_options` is redirected from wp-admin to `/app/` (admin-ajax.php and admin-post.php stay
open), sees no admin bar, and gets 401 (guest) or 403 from core `/wp/v2/users*`, `/wp/v2/media*` and
`/wp/v2/comments*`. `?author=` and `author_name` requests answer 404 and the users sitemap is disabled.
XML-RPC is off, and application passwords are unavailable to `rm_client` users. Removing a membership
(`RemoveMembership`, endpoint in T2.7) refuses the last active owner with 422 `last_owner` and destroys the
user's WordPress sessions when they have no active membership left in any account.

## Users management (T2.7)

Owners (`account.users.manage`) manage who can open the account:

- `GET /members` lists active members: public id, role, display name, email (null for mobile-only logins,
  whose address is a placeholder), mobile, and `is_me`.
- `PATCH /members/{id}` with `role` `owner` or `manager` changes a staff member's role. Nobody changes their own
  role (422 `own_role`), nobody grants or changes a role above their own (403), renter memberships keep their
  role (422 `role_change_not_allowed`), and the last active owner cannot be demoted (422 `last_owner`). The
  same role is a no-op. Changes are audited as `membership.role_changed`.
- `DELETE /members/{id}` removes a member through `RemoveMembership` (last owner 422 `last_owner`; removing
  yourself 422 `own_membership`).
- A removed member who accepts a new invitation gets their old membership row back with the invited role
  (`membership.reactivated`), because `(account_id, user_id)` is unique; an active member still gets 409
  `already_member`.
- Invitation links are `/app/invite#<token>`: the token stays in the URL fragment, so it never reaches server
  logs or `Referer` headers. The page lets a signed-in user join with their login, lets a guest create one,
  and sends a guest whose contact already has a login to sign in first and come back.

## Account settings (T3.1)

Owners (`account.settings.manage`) read and replace the account's settings:

- `GET /settings` returns `timezone`, `currency`, `locale`, `receipt_prefix`, `display_name`, `rounding_mode`,
  `rounding_unit` (minor units) and `default_grace_days`.
- `PUT /settings` takes all eight fields (unknown fields are 400). Rules live in
  `Settings\Domain\AccountSettings` and every invalid field is reported at once under `details.fields`:
  timezone must be a PHP time zone identifier; currency one of EGP, SAR, AED, QAR, USD, EUR, GBP (two minor
  digits); locale `ar` or `en`; receipt prefix 1–20 of `A-Z 0-9 - /`, starting with a letter or digit
  (currency and prefix are upper-cased); display name up to 190 characters or null; rounding mode `half_up`
  or `half_even`; rounding unit 1, 5, 10, 25, 50 or 100 minor units; grace days 0–90.
- The row is locked while it is compared and written. Saving the same values writes nothing; otherwise the
  change is audited as `settings.updated` with only the fields that changed.
- `GET /settings/logo` answers `{id}`, the document in use as the account's logo or null. `PUT /settings/logo` takes
  `document_id`, a picture uploaded to `POST /documents` with type `account_logo`; `DELETE /settings/logo` removes it.
  The logo is an internal document, so renters see it only on the papers they are given. A replaced logo is kept
  because a receipt names the logo it was issued under; DELETE removes the replaced ones too.

## Units (T3.2)

Owners and managers hold `units.view` and `units.manage`; renters hold `units.view` for their own units only.

- `GET /units` lists active units by name, 25 a page (`page`, `per_page` up to 100). Filters: `type`, `status`
  (`available`, `maintenance`, `inactive`, `rented`, `reserved`), `archived=1` for archived units, and `q` for
  part of the name. Unknown query fields are 400.
- `GET /units/{id}`, `POST /units` (`name`, `type`, optional `availability_flag`, `address`, `notes`),
  `PATCH /units/{id}` (any of those fields), `POST /units/{id}/archive` and `POST /units/{id}/restore`. Each
  change is audited (`unit.created`, `unit.updated` with the changed fields, `unit.archived`, `unit.restored`).
- `status` is derived (DOMAIN §5): `rented` or `reserved` when `Leasing\Api\Query\UnitOccupancy` reports an
  active contract, otherwise the stored flag. Until Phase 4 that query reports no contracts, so every unit shows
  its flag, archiving is never blocked, and renters see no units. A unit with an active contract cannot be
  archived (422 `unit_has_active_contract`).
- Renters get only `id`, `name`, `type` and `address`, and a unit that is not theirs answers 404.
- `units.max` comes from the account's plan or override (`Kernel\Entitlements\Entitlements`, see Plans below).
  Archived units do not count, so a restore checks the limit too. Over the limit is 422 `limit_reached` with
  `details.key` and `details.limit`. The check runs under the account's `units.quota` sequence row lock, so two
  creates in one account wait for each other (tests/Integration/UnitQuotaConcurrencyTest.php).

## Renters (T3.3)

Owners and managers hold `renters.view`, `renters.manage` and `renters.sensitive.view`; renters hold `renters.view`
and `renters.sensitive.view` for their own record only.

- `GET /renters` lists active renters by name, 25 a page. Filters: `party_type` (`individual`, `company`),
  `archived=1`, and `q` for part of the name, mobile or email.
- `GET /renters/{id}`, `POST /renters` (`party_type`, `full_name`, optional `mobile`, `email`, `employer`,
  `emergency_contact` {`name`, `mobile`, `relation`} and `id_number`), `PATCH /renters/{id}` (any of those;
  `id_number: null` clears it), `POST /renters/{id}/archive` and `/restore`. Changes are audited (`renter.created`,
  `renter.updated`, `renter.archived`, `renter.restored`). A renter with an active contract cannot be archived
  (422 `renter_has_active_contract`, through `Leasing\Api\Query\RenterContracts`; no contracts until Phase 4).
- Mobile numbers and emails are stored in sign-in form (`01…` becomes `+201…`), so they can become the
  renter's portal login unchanged.
- The id number (national id, or a company's registration number: 4 to 32 letters or digits after spaces and
  dashes are dropped) is sealed with libsodium XChaCha20-Poly1305, bound to the account, and never returned by
  list or detail: they show `id_number_last4` only. Audit entries carry the last four, never the number.
- `POST /renters/{id}/reveal-id` returns `{id_number}` and writes `renter.id_revealed` with the actor; 20 a
  minute per user. Renters can reveal their own.
- `POST /renters/{id}/invite` issues a renter invitation to the renter's own email and/or mobile (400
  `contact` required when both are empty, 422 `renter_archived` for an archived renter) and returns `{id, token,
  expires_at}` once. A new invitation revokes the renter's earlier pending ones. Accepting ties the new member to
  the renter record; a renter that a member already holds answers 409 `renter_already_linked`, on invite and on
  accept. `portal` in the staff view is `none`, `invited` or `active`, read from Identity
  (`Identity\Api\RenterPortal`), so removing the member turns it back to `none`.
- A renter sees their own record without `portal` and the dates, and anything else answers 404.


## Documents (T3.5)

- `POST /documents` (multipart: `file` and `type`) needs `documents.manage` (owner, manager) and is limited to
  60 uploads a minute per user. Renters cannot upload yet; payment proofs arrive with T6.1.
- `GET /documents/{id}` and `GET /documents/{id}/download` need `documents.view`. Staff see every document of the
  account. A renter sees a document only when it is attached, carries their `renter_id` and is not `internal`;
  anything else, including another account's document, answers 404.
- The file's real format comes from its bytes (`finfo`), never from the name or the browser's MIME. Only JPG,
  PNG, WebP and PDF are kept. Images are decoded and written again with GD (Imagick as fallback), which turns them
  upright and drops EXIF, GPS and anything after the image data; pictures over 6000 px a side are refused before
  decoding. PDFs must start with `%PDF-` and are stored as uploaded.
- Downloads are always attachments with `nosniff`, `Content-Security-Policy: default-src 'none'; sandbox` and
  `Cache-Control: private, no-store`. Downloads of sensitive types (`renter_id`, `payment_proof`) write
  `document.downloaded` to the audit log; uploads, attaches and purges are audited for every type.
- Other modules claim a pending document through `Documents\Api\DocumentLinker::attach()` inside their own unit of
  work, naming the owner, the renter who may see it and whether it is internal. A document belongs to one owner.
- `DocumentSweep` runs hourly through Action Scheduler and removes pending documents older than 24 hours, one
  account at a time in an explicit system context.

## Contracts (T4.6)

Owners and managers hold `contracts.view` and `contracts.manage`; renters hold `contracts.view` for their own
contracts only.

- `GET /contracts` lists contracts by start date, newest first, 25 a page. Filters: `status` (`draft`, `active`,
  `terminated`, `ended`, `discarded`), `unit_id` and `renter_id` (public ids; an unknown id gives an empty page).
- `GET /contracts/{id}` adds the opening balance (staff only), the rent amendments and the contract's charges.
- `POST /contracts`, `PATCH /contracts/{id}` (drafts only), `POST /contracts/preview` (the charges a set of terms
  would create; nothing is stored), `GET /contracts/{id}/schedule` (the charges a stored draft would create),
  `PUT /contracts/{id}/opening-balance`, `POST /contracts/{id}/renew` (optional `keep_deposit`),
  `POST /contracts/{id}/close` and `POST /contracts/{id}/discard` need `contracts.manage`.
- `POST /contracts/{id}/activate`, `/terminate` (`termination_date`) and `/amendments` (`effective_date`, `rent`)
  change charges, so they need an `Idempotency-Key`.
- Money fields (`rent`, `deposit`, opening `arrears[].amount`, `deposit_held`, `credit`) are
  `{"amount", "currency"}` in the account currency; another currency is `currency_mismatch`. `late_fee_value`
  and `increase_value` stay plain integers: minor units for a fixed value, basis points for a percent.
- A renter sees only their own contracts that are active, terminated or ended; drafts, discarded contracts and
  anyone else's contract answer 404, and a renter's detail has no opening balance.

## Plans and limits (T9.1)

- Plans live in `rm_plans`, `rm_plan_versions` and `rm_plan_entitlements`; each account has one row in
  `rm_subscriptions`. Values never change inside a version. Seeds and defaults are in docs/QUESTIONS.md (T9.1).
- Modules read limits through the Kernel contract `Entitlements` (Platform provides it, scoped per account); no
  module depends on Platform. An account with no subscription gets 0 for every key, so nothing new can be made.
- A platform admin's row in `rm_account_overrides` replaces the plan value until it expires or is revoked
  (`Platform\Domain\EntitlementResolver`).
- Limits are checked on create only: `units.max` on unit create and restore, `users.max` (active owners and
  managers plus usable staff invitations) on staff invitation create under the `users.quota` lock, and `storage.mb`
  on uploads. Over a limit is 422 `limit_reached` with `details.key` and `details.limit`.

## Access mode (T9.2)

- Gate 1 reads `Kernel\Entitlements\AccountStanding` (Platform's `WpdbAccountStanding`, with the rules in
  `Platform\Domain\AccessPolicy`) on every request, so an admin's change applies at once.
- Every non-GET route is a write. Read-only answers 409 `account_read_only`, except `account.export`. Blocked answers
  403 `account_blocked` (except `account.export`, which only the owner holds), with `details.support_message` when
  the platform admin set one; renters keep `receipts.view`, `charges.view`, `payments.view` and `renters.view` (their
  own records only).
- `GET /me` returns `current.access`: `mode` and `banner` (`kind` trial, past_due, read_only or blocked, `ends_at` in
  UTC, and the admin's `message`). Grace days and messages live in the `rm_platform_settings` option.

## System Admin screens (T9.3)

- WP-admin → Rental Manager → Accounts, for users with `manage_options` only; every form carries a nonce. The page
  lists accounts (search by name or account id; filter by account status, plan and subscription status), creates an
  account, and keeps the platform settings (grace days and banner messages).
- One account (`?account=<public id>`) shows the plan, access mode, usage against each limit, overrides and the latest
  50 audit rows. Its actions are extend (active until the end of a UTC day), change plan (latest version), suspend,
  reactivate, grant an override (with an optional expiry) and revoke one.
- Every action needs a reason (up to 500 characters). The admin acts in the account's scope as a `system_admin` actor,
  and the audit row keeps the reason in `meta_json.reason`.
- Two-factor sign-in for the admin is not enforced by the plugin. PLAN D4 has a vetted 2FA plugin on the admin
  account, which Ahmed picks.

## Support access (T9.4)

- A System Admin asks for access on the account's admin page: read-only or read and write, 1 to 72 hours, and a
  reason. The owner answers in Settings (`GET /support-grants`, `POST /support-grants/{id}/approve|reject|revoke`,
  permission `account.support.approve`). Owners can answer while the account is read-only.
- An approved grant runs for its hours from approval. While it is live the admin opens the account with
  `X-RM-Account`: the context is actor `support` with manager permissions, so no users, settings, export or support
  answers. Audit rows keep the admin as `actor_user_id` and the account in `on_behalf_of_account`.
- A read-only grant answers 403 `support_read_only` to every write, to revealing a renter's id and to downloading a
  sensitive document.
- A revoked or expired grant opens nothing (the account answers 404, as for any account without a membership). A
  request the owner does not answer within 72 hours lapses. State comes from the dates; no job closes grants.
- `GET /me` lists live grants as `support` entries in `memberships` and returns `current.support` (`scope`,
  `expires_at`); the app shows a permanent support banner.

## Data export (T9.5)

- The owner asks for an export in Settings (`POST /exports` with optional `include_documents`, answered 202), lists
  recent ones (`GET /exports`) and downloads a ready one (`GET /exports/{id}/download`). All three need
  `account.export`, which only the owner holds, and all three work while the account is read-only or blocked.
- The ZIP is built by the `export.requested` outbox listener: one CSV per business table read by Reporting (read-only,
  account-scoped), a README and, when asked, the attached documents' files. It is kept in private storage and the
  link works for 24 hours; another account's export answers 404, as does an expired one. A daily job deletes the file.
- Requests and downloads are audited (`export.requested`, `export.downloaded`). One export builds at a time (409
  `export_in_progress`); `POST /exports` allows five requests an hour.

## Dashboard (T10.1)

- `GET /dashboard` needs `reports.view` (owners and managers; renters and support without it get 403). It is read
  by Reporting only, every statement bound to the context's account, and runs in at most ten queries whatever the
  account's size (a test reads MySQL's own statement counter).
- It returns key figures (units rented of total, collected and expected this month, overdue total, deposits held,
  payments waiting for review), the attention list (pending payments, overdue charges, contracts that ended but were
  not closed, contracts ending within 60 days and not renewed, open maintenance), the five largest overdue charges,
  the five contracts ending soonest, the five oldest open maintenance requests and six months of collected against
  expected. Collected is money applied to non-deposit charges, dated by the payment's received date; reversed
  allocations no longer count. Expected is what fell due in the month less waived amounts, without cancelled
  charges or deposits. Amounts are in the account currency.

## Reports (T10.2)

- `GET /reports/overdue`, `/reports/income`, `/reports/receipts` and `/reports/deposits`, each with `/csv` and `/pdf`
  copies of the same view, need `reports.view` (owners and managers; renters get 403). They are read by Reporting
  only, every statement bound to the context's account. A `renter_id` or `unit_id` filter from another account, or
  one that cannot be an id, answers 404 as the record itself would; an unknown query field answers 400.
- Overdue lists open charges past their due date and grace days, grouped by age (1–30, 31–60, 61–90 and over 90
  days) with a total per group. Income compares collected with expected by month (same definitions as the
  dashboard), the current year by default and at most 24 months at a time. The receipt register covers this month by
  default and at most 366 days, with issued and voided totals apart. Deposits lists what each contract holds now,
  following deposits moved to a renewal, largest first.
- The renter statement is the T5.8 statement (`GET /renters/{id}/statement`, `payments.view`), opened from the
  reports page.
- CSV files start with a UTF-8 BOM and neutralise cells that a spreadsheet would read as formulas; PDFs are
  right-to-left in Arabic and written in the account's document language.

## Unit statement (T10.3)

- `GET /units/{id}/statement?year=YYYY`, with `/csv` and `/pdf`, needs `reports.view` (owners and managers; renters
  get 403). Another account's unit, or an id that cannot be one, answers 404 (isolation fixture
  `UnitStatementFixture`). `year` is 2000–2100 and defaults to the current year in the account's time zone.
- For each month: expected and collected on the unit's charges (the dashboard's rules, deposits left out), expenses
  on the unit that are not deleted (archived ones still count), net as collected less expenses, and days let. Days let
  come from contracts that were activated (active, ended or terminated), from start to termination or end date,
  joined where they overlap so no day counts twice, and counted only up to today.
