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
active membership with its account's public id and name, and `current` (account, role, permissions) when the header
or a single membership picks an account; with several memberships and no header `current` is null.
