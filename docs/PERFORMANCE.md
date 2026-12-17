# Performance

PLAN T11.2 asks for 500 accounts × 10 units × 3 years of data, the p95 of the main endpoints, missing indexes and an
N+1 audit. `tests/Performance/EndpointLatencyTest.php` does all four.

## How to run

```bash
export RM_ALLOW_TEST_DB_RESET=1 WP_CORE_DIR=/tmp/rm-integration-core WP_TESTS_DIR=/tmp/rm-integration-tests
composer perf                               # seed, measure, assert budgets
RM_PERF_REPORT=/tmp/perf.md composer perf   # also write the table to a file
RM_PERF_EXPLAIN=1 composer perf             # also EXPLAIN every statement the endpoints ran
```

The suite is not part of `composer check` or CI: it seeds about a million rows and takes a minute. It runs inside the
test's transaction, so nothing is left in the test database afterwards.

## What it seeds

One template account is built through the REST API, so every row is one the app itself writes: 10 units and renters,
four-year monthly contracts that started 36 months ago with a deposit, a payment for every month (three units leave
their last two months open, so overdue lists are not empty) and a quarterly maintenance expense. The template is then
copied 499 times with `INSERT … SELECT`, shifting every id and account reference and rewriting public ids, so the
copies have the same shape as real accounts. Forty sampled accounts get their own owner user; the measurements cycle
through them so no account is served warm from one run.

## Budget

Each endpoint must keep its p95 under **300 ms** in process and run at most **40 SQL statements** per request.
Statements are counted with `SHOW SESSION STATUS LIKE 'Questions'`, because `Kernel\Db\Connection` uses mysqli directly
and WordPress's `query` filter never sees it.

## Result (2026-12-17, local MariaDB 10.11, PHP 8.3)

Seeded 500 accounts in 29 s: 5,000 units, 5,000 contracts, 245,000 charges, 180,500 transactions, 185,500
allocations, 180,500 receipts and 63,500 expenses.

| Endpoint | p50 ms | p95 ms | max ms | queries |
| --- | ---: | ---: | ---: | ---: |
| GET /me | 2.5 | 3.7 | 6.7 | 9 |
| GET /dashboard | 12.4 | 15.1 | 16.8 | 10 |
| GET /units | 3.3 | 4.0 | 4.0 | 7 |
| GET /units/{id} | 2.5 | 3.1 | 3.1 | 6 |
| GET /units/{id}/statement | 5.4 | 7.0 | 7.4 | 9 |
| GET /renters | 2.3 | 3.9 | 6.4 | 7 |
| GET /renters/{id} | 2.8 | 4.9 | 7.2 | 6 |
| GET /renters/{id}/statement | 5.8 | 7.9 | 12.1 | 8 |
| GET /contracts | 3.1 | 4.8 | 5.3 | 9 |
| GET /contracts/{id} | 3.5 | 5.3 | 5.6 | 11 |
| GET /charges | 4.5 | 5.1 | 5.6 | 6 |
| GET /receipts | 4.9 | 6.8 | 7.4 | 5 |
| GET /deposits | 5.4 | 6.8 | 7.4 | 11 |
| GET /expenses | 3.8 | 4.4 | 4.8 | 7 |
| GET /activity (contract) | 1.5 | 2.2 | 2.4 | 5 |
| GET /notifications/unread-count | 1.5 | 2.0 | 2.4 | 4 |
| GET /reports/overdue | 2.9 | 3.6 | 4.1 | 5 |
| GET /reports/income | 6.0 | 6.6 | 7.1 | 6 |
| GET /reports/receipts | 2.8 | 3.3 | 5.4 | 5 |
| GET /reports/deposits | 4.5 | 5.7 | 6.6 | 8 |

These are in-process timings (no web server, PHP-FPM or network), so they show the cost of the app's own work; a
shared host adds its own overhead on top.

## Indexes

With `RM_PERF_EXPLAIN=1` the suite logs every statement through MySQL's general log and EXPLAINs it, listing any plan
that scans an rm table (`type ALL`, more than 100 rows) or sorts more than 1,000 rows in a filesort. The run above
listed none, so no index was added: every account-scoped read already uses an index that starts with `account_id`.

## N+1 reads found and fixed

| Endpoint | Before | After | Fix |
| --- | ---: | ---: | --- |
| GET /me (500 memberships) | 507 | 9 | `AccountDirectory::findMany()` reads all accounts in one query |
| GET /units (10 units) | 17 | 7 | `ListUnits` reads occupancy once and passes it to `UnitAccess::view()` |
| GET /deposits | 29 | 11 | `ContractStore::findByIds()`, `PayerDirectory::byIds()` and `Parties::byIds()` read in batches |

`tests/Api/QueryCountTest.php` keeps them fixed: the statement count of GET /units must be the same for 2 and 12 units,
and of GET /me for 1 and 2 memberships. It runs in CI with the API suite.
