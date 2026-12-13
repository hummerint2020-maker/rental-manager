# QUESTIONS.md

Agents add open questions here. Ahmed answers inline and moves resolved items to "Resolved".

| Task | Question | Options | Recommended default | Answer |
| --- | --- | --- | --- | --- |
| T2.1 | Which defaults should account provisioning use where the plan is silent? | Per-account choices at creation; fixed defaults that the owner edits later | System Admin creates accounts from a wp-admin page (manage_options). The account row is inserted as closed, then one unit of work adds settings, the owner membership, activation and audit; a failure deletes the placeholder. Settings default to Africa/Cairo, EGP, ar, RCPT-, half_up rounding to 100 minor units, 0 grace days. A new owner gets a WordPress user with the rm_client role and WordPress's set-password email; an existing user with that email is reused. Modules add WordPress hooks through an optional ModuleDefinition hooks callback | Pending; reversible defaults applied |
| T1.9 | Which defaults should the REST base use where the plan is silent? | Per-request choices in each module; one Kernel default | Keep rm_idempotency_keys in the Kernel (tenant table with account_id, unique per account, user and hashed key; claim committed outside the business transaction; a stuck claim answers 409, never re-runs). rm_rate_limits is a control-plane table without account_id, fixed windows per route and user or IP; RateLimiter::prune() exists but is not scheduled yet. Lists default to 25 per page, max 100. Until Phase 2 binds the real authorizer, every non-public route fails closed | Pending; reversible infrastructure defaults applied, see HTTP.md |
| T1.7 | Which dispatch timing and retry limits should shared hosting use? | Shorter polling or a longer retry window | Scan up to 50 per minute. Retry after 1, 2, 4 and 8 minutes. Dead-letter the fifth failure. Recover interrupted claims after five minutes. | Pending, reversible infrastructure defaults in OUTBOX.md |
| T1.3 | How should partially applied DDL, lock contention and an older deployed binary behave? | Automatically replay incomplete DDL; stop for operator reconciliation | Persist a started journal entry before up; an unfinished entry blocks replay and later migrations. Use a zero-timeout session advisory lock, reject unknown applied migrations/downgrades, and update the plugin-level version marker only after success. Activation fails with a localized message; normal requests fail closed for the plugin until repaired. Recovery requires an operator to reconcile the actual schema, never automatic deletion of history | Pending; reversible infrastructure defaults applied; see MIGRATIONS.md |
| T1.3 | Where are migrations discovered and which version triggers upgrades? | Per-module independent histories; one ordered root directory | One global catalog of numbered files returning Migration instances under migrations/, with duplicate numbers rejected before DB writes. Read the existing plugin header version, check rm_schema_version on init, and recheck the persisted marker under the lock. Activation always verifies the journal. Empty module migration metadata remains reserved until modules introduce migrations | Pending; reversible registration/lifecycle defaults applied |
| T1.2 | Audit/outbox tables and writers arrive in T1.6/T1.7. How should UnitOfWork persist batches before those tasks? | Add the schemas early; require an injected flusher and defer production binding | Require an explicit flusher that uses the same Connection before commit, with no default no-op. Keep payloads opaque and test real writes in disposable fixtures; add durable writers in their planned tasks | Pending; reversible infrastructure default applied, see DB.md |
| T1.2 | wpdb can reconnect/replay a query after transaction loss. Which execution path should the prepared facade use? | Standard wpdb query replay; wpdb preparation with direct use of its existing mysqli handle | Use wpdb prepare/remove_placeholder_escape with the existing native handle, sanitized last_error and numeric errno; no reconnect/replay or ambiguous-error retries. Failed savepoint rollback poisons the wrapper | Pending; reversible infrastructure adapter default applied, see DB.md |
| T1.1 | Which defaults should the minimal container and currently unused module metadata use? | Require an explicit lifetime for every registration; singleton defaults with explicit transient opt-in | set accepts instances or project class bindings; factory accepts a registration closure with Lifetime::Singleton by default; implicit autowiring is singleton per container. Declared constructor defaults take precedence; required scalar/untyped/union/intersection/reference parameters need a factory. ModuleDefinition services is an optional registration callback; routes/migrations/listeners/jobs remain opaque lists until their tasks define contracts | Pending; reversible infrastructure defaults applied and documented in CONTAINER.md |
| T0.6 | System Health has no tenant account. How should its canary comply with account-scoped job/cache rules? | Wait for tenant context; keep the diagnostic separate from tenant jobs | Reserve rm_health_canary/rm-health and short-lived rm_health_* transients for this System-Admin-only control-plane diagnostic, carrying only a random acknowledgement token. Never use it for tenant work; tenant jobs still require account_id and AccountContext | Pending; reversible diagnostic-only default applied |
| T0.6 | T3.4 provides production PrivateStorage later. What should the hosting canary exercise now? | Introduce the full storage service early; use a disposable probe with the planned fallback protection | Probe a random uploads subdirectory with .htaccess deny/index.php, a public control file and a private marker, then remove only probe files. Require control HTTP 200 and private HTTP 403/404 without redirects or marker leakage; transport errors fail. T3.4 must replace this adapter with the actual configured storage | Pending; reversible spike default applied |
| T0.6 | How can the health spike verify FK/rollback and runner reachability without touching tenant data or claiming external cron configuration is known? | Read configuration only; disposable database tables and a real scheduler canary | Use a separate DB connection with random disposable InnoDB tables and finally cleanup. Enqueue only an rm-health canary and report pending until its callback is observed, fail after two minutes; DISABLE_WP_CRON is a separate check, external cron remains a human verification | Pending; reversible diagnostic default applied |
| T0.4 | The plan requires frontend build/test before T0.5 creates its manifest. How should CI handle the current placeholder without starting T0.5? | Gate the placeholder explicitly; implement the scaffold early; leave CI failing | Report the .gitkeep-only state explicitly, test that gate, and require npm ci/build/test automatically once package.json exists. Missing lockfiles/scripts or orphan source files fail | Pending; reversible CI default applied |
| T0.3 | WordPress 6.4's standard test bootstrap uses removed PHPUnit 9 APIs, while our fixed stack requires PHPUnit 10. Which bridge should the harness use? | Official installer, hook helpers and factories with a project PHPUnit 10 transactional base; downgrade PHPUnit; patch upstream classes | Keep PHPUnit 10, reuse the official test-library installer/helpers/factories without loading the legacy WP_UnitTestCase layer; no upstream patches or extra dependency | Pending; reversible harness default applied |
| T0.3 | Production account/membership migrations are scheduled for Phases 1–2. Where should World store its minimal two-account identity fixtures now? | Test-only rm_test_* tables; introduce production migrations early | Use test-only InnoDB tables with settings, memberships and renter links, composite account foreign keys; replace adapters as production migrations arrive | Pending; reversible fixture default applied |
| T0.2 | Units may call Leasing only for read-only queries, but no query API naming contract exists yet. How should the static graph distinguish those contracts? | Dedicated Leasing/Api/Query namespace; method-name convention; explicit attributes | Reserve Leasing/Api/Query for read-only contracts and allow Units to depend only on that API layer; verify implementations when Leasing is built | Pending; reversible naming default applied |
| T0.2 | AGENTS.md restricts WordPress to Infrastructure, but the plan places adapters such as Connection and Router directly under Kernel/Db and Kernel/Http. Which Kernel paths may use WordPress? | Require Infrastructure subfolders everywhere; recognize the planned Kernel adapter folders | Treat Db, Migrations, Outbox, Jobs, Sequences, Storage, Audit, Health, Http, Security and I18n as Kernel infrastructure; keep module access restricted to Infrastructure and pure Kernel values isolated | Pending; reversible static-check default applied |
| T0.2 | Deptrac cannot reliably detect bare $wpdb, function callbacks or SQL table strings. Add a parser dependency for the supplementary AST guard? | Reuse the already locked nikic/php-parser as a direct dev dependency; rely only on class dependencies | Declare the existing parser explicitly; no new runtime dependency or package version is introduced | Pending; reversible tooling default applied |
| T0.1 | Strauss 0.31 has Windows drive-path errors. Where should dependency prefixing run? | Linux/WSL; maintain Windows compatibility patches | Build isolated dependencies on Linux. Windows may use `composer install --no-scripts` for PHP checks; do not ship until the Linux prefixing and activation smoke checks pass | Pending; reversible default applied |

## Resolved

**Approved by Ahmed on 2026-11-18** (decisions delegated to the Claude review; the table rows above keep their
text until they are moved here after PR #25 merges). The recommended defaults stand for:
- T0.1 — prefix dependencies with Strauss on Linux/WSL/CI only.
- T0.2 — `Leasing/Api/Query` for read-only contracts; the listed Kernel folders are infrastructure; `nikic/php-parser` as a direct dev dependency.
- T0.3 — PHPUnit 10 bridge over the official test library (still required on WordPress 7.1.4); test-only `rm_test_*` fixtures until production migrations replace them in Phase 2.
- T0.4 — explicit frontend placeholder gate (now superseded by the real frontend).
- T0.6 — control-plane health canary, disposable storage probe (replaced in T3.4), separate DB connection with honest *pending*.
- T1.1 — container defaults, **with the review follow-ups in PLAN.md T1.5**: scoped lifetime per `AccountContext` (no singletons that depend on it) and a registered service wins over a constructor default.
- T1.2 — mandatory pre-commit flusher until T1.6/T1.7; WordPress prepare + native `mysqli` execution without reconnect/replay.


T1.3 finding 1 — Ahmed requires plugin-only schema gating: busy init requests return quietly;
real failures persist sanitized non-autoloaded metadata and suppress same-version automatic
retries. WordPress remains available; administrators recover through System Health. T1.9 REST
and T2.6 app surfaces must consult SchemaGate and return 503 with Retry-After when unavailable.
This supersedes the original whole-site failure behavior; incomplete DDL still requires manual
schema/journal reconciliation, never automatic history deletion.

T0.8 verification (no new decision): IBM Plex Sans Arabic Regular and Bold from the pinned
Google Fonts distribution (see assets/fonts/README.md) render joined Arabic correctly with
useOTL=0xFF and useKashida=0. The synthetic receipt was rendered and visually inspected for
joined Arabic in normal/bold text, mixed Latin references and Arabic-Indic amounts; contextual
initial/medial/final forms are also tested with the real mPDF OTL engine. Keep Plex as specified;
Noto Naskh Arabic fallback is unnecessary. Automatic language font switching is disabled so
Arabic and Latin share Plex and cannot request stripped CJK or other fallback fonts. The package
limit uses decimal MB (strictly less than 8,000,000 bytes), checked zipped and extracted.
No new dependency or business-rule question; real-host visual confirmation remains [AHMED].

T0.7 verification (no new decision): the pinned WordPress 7.1.4 test bootstrap and abstract test
case still call parseTestMethodAnnotations, which is unavailable in our PHPUnit 10 path. Retain
the existing T0.3 bridge/default, with the upstream evidence and reproduction in TESTING.md.
The T0.3 pending decision above is not treated as owner approval by this verification.

T0.5 — Ahmed approved Playwright as the only frontend test framework. Use it against the
production build and for frontend guard tests; no separate DOM/unit-test runner. TypeScript
declarations and the official @tailwindcss/vite integration remain development dependencies.
Run the build and install Chromium before npm test.

T0.1 review follow-up: the root requirement now uses sodium instead of GD. mPDF itself still
requires GD transitively. Keep its declared platform requirement intact; evaluate that constraint
alongside the GD/Imagick hosting checks and PDF spike in T0.6 before promising Imagick-only hosting.
