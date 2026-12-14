# AUTHORIZATION.md

Every non-public action runs `Modules\Identity\Api\Authorizer::authorize($context, $permission, $write, $resource, $entitlement)`.
The gates run in the order AGENTS.md fixes:

1. **Access mode** (`Identity\Application\AccessModes`, stubbed as `full` by `FullAccessModes` until Phase 9).
   `read_only` rejects writes with 409 `account_read_only`, except `account.export`. `blocked` answers 403
   `account_blocked`, except renter reads of `receipts.view`, `charges.view` and `payments.view` (their statement).
2. **Permission**: `Identity\Domain\RolePermissions`, the static map of DOMAIN §2. A missing grant is 403
   `permission_denied`. Unknown roles (including `system_admin`) hold nothing. An unknown permission name throws,
   because it is a programming error. Renter grants are `Scope::Own` and require `renter_id` in the context.
3. **Resource policy**: an optional `Identity\Api\ResourcePolicy` for one loaded resource. `false` is 404, never 403.
   Renter list queries must still filter by `renter_id` themselves (RenterScope arrives with those modules).
4. **Entitlement**: an optional `Identity\Api\Entitlement`, run last, only where the action consumes a plan limit or feature.

`Role::canGrant()` encodes "cannot grant a role higher than your own"; T2.7 uses it with the self-change and
last-owner rules. `maintenance.create` splits the renter's "own view + create" maintenance cell out of
`maintenance.manage`.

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
account's `locale` setting) when the header or a single membership picks an account; with several memberships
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

