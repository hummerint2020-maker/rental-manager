# HTTP (T1.9 REST base)

All Rental Manager endpoints live under `rental-manager/v1` and are declared through
`Kernel\Http\Router`. Modules return `Kernel\Http\Route` objects from `ModuleDefinition::routes`;
the Kernel adds them to the router during boot. Nothing registers `register_rest_route` directly.

## Declaring a route

```php
new Route('POST', '/payments', PaymentController::class, 'create', 'payments.record', idempotent: true);
new Route('GET', '/status', StatusController::class, 'show', public: true, rateLimit: new RateLimit(30, 60));
```

- Every route declares exactly one of a dotted permission (`units.view`) or `public: true`.
- `idempotent: true` is only for authenticated, state-changing routes (all financial POSTs).
- Controllers extend `BaseController`, take a `Request` and return a `Response`.
- A controller that needs `AccountContext` must be registered with `Lifetime::Scoped`. Implicit
  autowiring is a singleton and fails for context-bound classes.
- Controllers stay thin: validate with `Input`, `PageRequest` and `ListQuery`, then call Application.

## Request pipeline

`Router::dispatch` runs, in this order:

1. `SchemaGate::isReady()`. When false: `503`, `Retry-After: 60`, code `schema_unavailable`.
2. Build the request. A non-object JSON body is `invalid_body`. Any `account_id` in the query or body,
   at any depth, is `account_id_not_allowed` (400).
3. Rate limit, when the route has one (bucket per route and user, or per route and IP for guests).
4. Authorization for non-public routes: `RouteAuthorizer::authorize(permission, userId, X-RM-Account, write)`
   returns the `AccountContext`, and the container is scoped to it. `write` is true for every method but GET.
   Platform binds `AccountResolver` (see AUTHORIZATION.md); `FailClosedAuthorizer` remains the Kernel
   fallback when no module binds one (401 for guests, 403 otherwise).
5. `Idempotency-Key` for idempotent routes, then the controller.

Every response carries `X-Request-Id` and `Cache-Control: private, no-store`.

## Envelopes and status codes

Success: `{"data": ..., "meta": {...}}` (204 has no body). Lists use `meta: {page, per_page, total}`.

Error: `{"error": {"code", "message", "details", "request_id"}}`. `message` is localized.

| Exception (Kernel\Errors) | Status |
| --- | --- |
| `ValidationFailed` (details.fields: field → reason) | 400 |
| `Unauthenticated` | 401 |
| `PermissionDenied` (inside the caller's own account) | 403 |
| `NotFound` (also another tenant's resource) | 404 |
| `Conflict` | 409 |
| `DomainRuleException` | 422 |
| `RateLimited` (`Retry-After`) | 429 |
| anything else | 500 `internal_error`, details only in the server log with the request id |

Field reasons are stable: `required`, `invalid`, `too_long`, `too_small`, `too_large`, `not_allowed`, `unknown`.

## Idempotency

Table `{prefix}rm_idempotency_keys`, unique on `(account_id, user_id, key_hash)`; the key is stored as
a SHA-256 hash. The fingerprint is a SHA-256 of the route id, path parameters and the body with keys
sorted, so key order does not matter.

- The claim is a committed `INSERT ... ON DUPLICATE KEY UPDATE` outside the business transaction.
- Same key and same fingerprint after completion: the stored status and body are replayed with
  `Idempotent-Replayed: true`, and the handler does not run again.
- Same key with a different fingerprint: 409 `idempotency_key_reused`.
- A claim that is still processing answers 409 `idempotency_in_progress` instead of running twice.
- When the handler throws, the claim is released so the client can retry with the same key.
  If the release itself fails, the stuck claim keeps answering 409, which is the safe side.

## Rate limiter

Table `{prefix}rm_rate_limits` is control-plane (no `account_id`): one row per hashed bucket and
fixed window, incremented with `ON DUPLICATE KEY UPDATE`. `RateLimiter::prune()` removes windows
older than two days; scheduling it is an open item in QUESTIONS.md.
