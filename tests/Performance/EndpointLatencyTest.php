<?php

declare(strict_types=1);

namespace RentalManager\Tests\Performance;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

/**
 * PLAN T11.2: 500 accounts × 10 units × 3 years of rent, payments, receipts and expenses, then the p95 time and
 * the query count of the main GET endpoints. Not part of CI: run with `composer perf` (see docs/PERFORMANCE.md).
 *
 * One account is built through the API, so its rows are what the app really writes; the other 499 are SQL copies
 * of it with every id moved by a stride and every public id given a copy prefix. The whole run is one transaction
 * and is rolled back at the end.
 */
final class EndpointLatencyTest extends DatabaseTestCase
{
    private const ACCOUNTS = 500;
    private const UNITS = 10;
    private const MONTHS = 36;
    private const SAMPLES = 40;
    /** In-process budget for one request's p95, in milliseconds (docs/QUESTIONS.md T11.2). */
    private const BUDGET_MS = 300.0;
    /** A request that needs more queries than this is checked for N+1 by hand. */
    private const QUERY_BUDGET = 40;
    /** Tables a copy leaves out: per-request, per-job or per-export rows that say nothing about reads. */
    private const SKIP = ['accounts', 'outbox', 'idempotency_keys', 'job_runs', 'exports', 'support_grants'];

    private World $world;
    private int $base = 0;
    private int $stride = 1;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        $this->world = new World($this->db);
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testMainEndpointsStayWithinBudgetAt500Accounts(): void
    {
        $started = microtime(true);
        $template = $this->buildTemplate();
        $accounts = $this->copyTemplate($template);
        $seeded = microtime(true) - $started;
        $this->report(sprintf(
            'Seeded %d accounts in %.0f s: %s',
            count($accounts),
            $seeded,
            $this->rowCounts()
        ));

        $failures = [];
        $lines = ['| Endpoint | p50 ms | p95 ms | max ms | queries |', '| --- | ---: | ---: | ---: | ---: |'];
        foreach ($this->endpoints() as $label => $path) {
            $times = [];
            $counts = [];
            $picked = array_slice($accounts, 0, self::SAMPLES);
            $this->call($picked[0]['owner'], $picked[0], $path); // warm caches and the opcode cache
            foreach ($picked as $account) {
                $before = $this->statements();
                $begin = hrtime(true);
                $status = $this->call($account['owner'], $account, $path);
                $times[] = (hrtime(true) - $begin) / 1e6;
                $counts[] = $this->statements() - $before - 1;
                self::assertSame(200, $status, $label . ' for ' . $account['public_id']);
            }
            sort($times);
            $p95 = $times[(int) ceil(0.95 * count($times)) - 1];
            $p50 = $times[(int) floor(0.5 * count($times))];
            $lines[] = sprintf(
                '| %s | %.1f | %.1f | %.1f | %d |',
                $label,
                $p50,
                $p95,
                end($times),
                max($counts)
            );
            if ($p95 > self::BUDGET_MS) {
                $failures[] = sprintf('%s p95 %.1f ms', $label, $p95);
            }
            if (max($counts) > self::QUERY_BUDGET) {
                $failures[] = sprintf('%s needs %d queries', $label, max($counts));
            }
        }
        $this->report(implode("\n", $lines));
        if (getenv('RM_PERF_EXPLAIN') === '1') {
            $this->report($this->explainAll($accounts[0]['owner'], $accounts[0]));
        }
        self::assertSame([], $failures);
    }

    /** @return array<string, string> label => path with {unit}, {renter} and {contract} placeholders */
    private function endpoints(): array
    {
        $year = (new DateTimeImmutable('now', new DateTimeZone('Africa/Cairo')))->format('Y');
        return [
            'GET /me' => '/me',
            'GET /dashboard' => '/dashboard',
            'GET /units' => '/units',
            'GET /units/{id}' => '/units/{unit}',
            'GET /units/{id}/statement' => '/units/{unit}/statement?year=' . $year,
            'GET /renters' => '/renters',
            'GET /renters/{id}' => '/renters/{renter}',
            'GET /renters/{id}/statement' => '/renters/{renter}/statement',
            'GET /contracts' => '/contracts',
            'GET /contracts/{id}' => '/contracts/{contract}',
            'GET /charges' => '/charges',
            'GET /receipts' => '/receipts',
            'GET /deposits' => '/deposits',
            'GET /expenses' => '/expenses',
            'GET /activity (contract)' => '/activity?scope=contract&id={contract}',
            'GET /notifications/unread-count' => '/notifications/unread-count',
            'GET /reports/overdue' => '/reports/overdue',
            'GET /reports/income' => '/reports/income',
            'GET /reports/receipts' => '/reports/receipts',
            'GET /reports/deposits' => '/reports/deposits',
        ];
    }

    /** @return int the template account id, built through the API */
    private function buildTemplate(): int
    {
        $owner = $this->world->a->user('owner');
        $tz = new DateTimeZone('Africa/Cairo');
        $today = new DateTimeImmutable('today', $tz);
        $start = $today->modify('first day of this month')->modify('-' . self::MONTHS . ' months');
        for ($u = 1; $u <= self::UNITS; $u++) {
            [$status, $body] = $this->post($owner, '/units', ['name' => 'شقة ' . $u, 'type' => 'apartment']);
            self::assertSame(201, $status, (string) wp_json_encode($body));
            $unit = $body['data']['id'];
            [$status, $body] = $this->post($owner, '/renters', [
                'party_type' => 'individual', 'full_name' => 'مستأجر ' . $u,
                'mobile' => sprintf('0101%07d', $u),
            ]);
            self::assertSame(201, $status, (string) wp_json_encode($body));
            $renter = $body['data']['id'];
            [$status, $body] = $this->post($owner, '/contracts', [
                'unit_id' => $unit, 'renter_id' => $renter, 'start_date' => $start->format('Y-m-d'),
                'end_date' => $start->modify('+4 years')->modify('-1 day')->format('Y-m-d'),
                'rent' => ['amount' => 500000 + $u * 10000, 'currency' => 'EGP'], 'frequency' => 1,
                'grace_days' => 5, 'deposit' => ['amount' => 1000000, 'currency' => 'EGP'],
            ]);
            self::assertSame(201, $status, (string) wp_json_encode($body));
            $contract = $body['data']['id'];
            $activate = '/contracts/' . $contract . '/activate';
            [$status, $body] = $this->post($owner, $activate, [], 'perf-act-' . $contract);
            self::assertSame(200, $status, (string) wp_json_encode($body));

            // Every month paid on time, except that the last two months stay open for three units.
            $months = $u <= 3 ? self::MONTHS - 2 : self::MONTHS + 1;
            for ($m = 0; $m < $months; $m++) {
                $day = $start->modify('+' . $m . ' months')->modify('+2 days');
                if ($day > $today) {
                    break;
                }
                $amount = 500000 + $u * 10000 + ($m === 0 ? 1000000 : 0);
                [$status, $body] = $this->post($owner, '/payments', [
                    'renter_id' => $renter, 'amount' => ['amount' => $amount, 'currency' => 'EGP'],
                    'received_on' => $day->format('Y-m-d'), 'method' => 'cash',
                ], 'perf-pay-' . $u . '-' . $m);
                self::assertSame(201, $status, (string) wp_json_encode($body));
                if ($m % 3 === 0) {
                    [$status, $body] = $this->post($owner, '/expenses', [
                        'unit_id' => $unit, 'spent_on' => $day->format('Y-m-d'), 'category' => 'maintenance',
                        'amount' => ['amount' => 25000, 'currency' => 'EGP'], 'method' => 'cash',
                        'responsibility' => 'owner',
                    ], 'perf-exp-' . $u . '-' . $m);
                    self::assertSame(201, $status, (string) wp_json_encode($body));
                }
            }
        }
        return $this->world->a->id;
    }

    /**
     * Copies every tenant row of the template into ACCOUNTS - 1 new accounts in one INSERT ... SELECT per table.
     * A BIGINT column named like another tenant table's id (unit_id, source_charge_id, ...) is moved by the same
     * stride as that table's id, so composite references stay inside the copy.
     *
     * @return list<array{public_id: string, unit: string, renter: string, contract: string, owner?: int}>
     */
    private function copyTemplate(int $template): array
    {
        $prefix = $this->db->prefix . 'rm_';
        $this->db->query('CREATE TEMPORARY TABLE rm_perf_copies (k INT UNSIGNED NOT NULL PRIMARY KEY)');
        $values = implode(',', array_map(static fn (int $k): string => '(' . $k . ')', range(1, self::ACCOUNTS - 1)));
        $this->db->query('INSERT INTO rm_perf_copies (k) VALUES ' . $values);

        $tables = $this->tenantTables($prefix);
        // Copy k gets id + base + k * stride: base clears every id in use, stride the widest template id range.
        $base = (int) $this->db->get_var('SELECT MAX(id) FROM ' . $prefix . 'accounts');
        $stride = 1;
        foreach ($tables as $table => $columns) {
            if (!isset($columns['id'])) {
                continue;
            }
            $range = $this->db->get_row($this->db->prepare(
                'SELECT MIN(id) AS low, MAX(id) AS high, (SELECT MAX(id) FROM %i) AS top FROM %i WHERE account_id = %d',
                $prefix . $table,
                $prefix . $table,
                $template
            ), ARRAY_A);
            $base = max($base, (int) $range['top']);
            $stride = max($stride, (int) $range['high'] - (int) $range['low'] + 1);
        }
        $this->base = $base + 1;
        $this->stride = $stride;

        $this->insertSelect($prefix . 'accounts', $this->columns($prefix . 'accounts'), $tables, 'id', $template);
        foreach ($tables as $table => $columns) {
            if (in_array($table, self::SKIP, true)) {
                continue;
            }
            $this->insertSelect($prefix . $table, $columns, $tables, 'account_id', $template);
        }

        $accounts = [];
        foreach ([0, ...range(1, self::ACCOUNTS - 1)] as $k) {
            $account = $k === 0 ? $template : $template + $this->offset($k);
            $accounts[] = [
                'public_id' => (string) $this->db->get_var($this->db->prepare(
                    'SELECT public_id FROM %i WHERE id = %d',
                    $prefix . 'accounts',
                    $account
                )),
                'unit' => $this->firstPublicId($prefix . 'units', $account),
                'renter' => $this->firstPublicId($prefix . 'renters', $account),
                'contract' => $this->firstPublicId($prefix . 'contracts', $account),
            ];
        }
        shuffle($accounts);
        foreach ($accounts as $i => $account) {
            $accounts[$i]['owner'] = $i < self::SAMPLES ? $this->ownerFor($account['public_id'], $prefix) : 0;
        }
        return $accounts;
    }

    /**
     * @param array<string, string> $columns name => type
     * @param array<string, array<string, string>> $tables
     */
    private function insertSelect(string $table, array $columns, array $tables, string $match, int $template): void
    {
        $references = $this->references($tables);
        $select = [];
        foreach ($columns as $column => $type) {
            $select[] = match (true) {
                $column === 'id' || $column === 'account_id' => 't.' . $column . ' + ' . $this->shift(),
                $column === 'public_id' => "CONCAT(LPAD(c.k, 4, '0'), SUBSTRING(t.public_id, 5))",
                $column === 'portal_user_id' => 'NULL',
                // Copies get users that do not exist, so no one user belongs to 500 accounts; the sampled
                // accounts get a real owner each below.
                $column === 'user_id' && str_ends_with($table, 'memberships') => 't.user_id + ' . $this->shift(),
                str_contains($type, 'bigint') && isset($references[$column]) => 't.`' . $column
                    . '` + ' . $this->shift(),
                default => 't.`' . $column . '`',
            };
        }
        $names = implode(', ', array_map(static fn (string $c): string => '`' . $c . '`', array_keys($columns)));
        $sql = 'INSERT INTO ' . $table . ' (' . $names . ') SELECT ' . implode(', ', $select)
            . ' FROM ' . $table . ' t JOIN rm_perf_copies c WHERE t.' . $match . ' = ' . $template;
        self::assertNotFalse($this->db->query($sql), $table . ': ' . $this->db->last_error);
    }

    /**
     * Columns that hold another tenant row's id: `<anything>_<table singular>_id` or a few known aliases.
     *
     * @param array<string, array<string, string>> $tables
     * @return array<string, true>
     */
    private function references(array $tables): array
    {
        $singular = [];
        foreach (array_keys($tables) as $table) {
            $singular[] = preg_replace('/(ies|s)$/', '', $table) ?? $table;
        }
        $references = ['submission_id' => true, 'request_id' => true, 'settlement_id' => true];
        foreach ($tables as $columns) {
            foreach (array_keys($columns) as $column) {
                foreach ($singular as $name) {
                    if ($column !== 'account_id' && str_ends_with($column, $name . '_id')) {
                        $references[$column] = true;
                    }
                }
            }
        }
        return $references;
    }

    /** @return array<string, array<string, string>> tenant table (no prefix) => columns */
    private function tenantTables(string $prefix): array
    {
        $tables = [];
        $names = $this->db->get_col($this->db->prepare(
            'SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
                . " AND COLUMN_NAME = 'account_id' AND TABLE_NAME LIKE %s",
            $this->db->esc_like($prefix) . '%'
        ));
        foreach ($names as $name) {
            $table = substr((string) $name, strlen($prefix));
            if (str_starts_with($table, 'test_')) {
                continue;
            }
            $tables[$table] = $this->columns((string) $name);
        }
        return $tables;
    }

    /**
     * RM_PERF_EXPLAIN=1 (needs a server where the test user may switch the general log on): EXPLAIN every SELECT
     * the endpoints run and list the ones that scan a table or sort many rows.
     *
     * @param array{public_id: string, unit: string, renter: string, contract: string, owner?: int} $account
     */
    private function explainAll(int $owner, array $account): string
    {
        $this->db->query("SET GLOBAL log_output = 'TABLE'");
        $lines = ['Plans that scan or sort (rows = optimizer estimate):'];
        foreach ($this->endpoints() as $label => $path) {
            // No TRUNCATE: it is DDL and would commit the seeded transaction.
            $since = (string) $this->db->get_var('SELECT NOW(6)');
            $this->db->query('SET GLOBAL general_log = 1');
            $this->call($owner, $account, $path);
            $this->db->query('SET GLOBAL general_log = 0');
            $statements = $this->db->get_col($this->db->prepare(
                "SELECT argument FROM mysql.general_log WHERE command_type = 'Query' AND thread_id = CONNECTION_ID()"
                    . ' AND event_time >= %s',
                $since
            ));
            foreach (array_unique(array_map('strval', $statements)) as $sql) {
                if (!str_starts_with(ltrim($sql), 'SELECT') || !str_contains($sql, $this->db->prefix . 'rm_')) {
                    continue;
                }
                foreach ((array) $this->db->get_results('EXPLAIN ' . $sql, ARRAY_A) as $plan) {
                    $rows = (int) ($plan['rows'] ?? 0);
                    $extra = (string) ($plan['Extra'] ?? '');
                    if ($plan['type'] === 'ALL' && $rows > 100 || str_contains($extra, 'filesort') && $rows > 1000) {
                        $lines[] = sprintf(
                            '- %s: %s type=%s key=%s rows=%d %s :: %s',
                            $label,
                            $plan['table'],
                            $plan['type'],
                            $plan['key'] ?? '-',
                            $rows,
                            $extra,
                            substr(preg_replace('/\s+/', ' ', $sql) ?? $sql, 0, 400)
                        );
                    }
                }
            }
        }
        return implode("\n", $lines);
    }

    /** Statements this MySQL session has run so far (each call adds one: its own SHOW). */
    private function statements(): int
    {
        $row = $this->db->get_row("SHOW SESSION STATUS LIKE 'Questions'", ARRAY_N);
        return (int) ($row[1] ?? 0);
    }

    /** SQL for how far copy `c.k` moves an id. */
    private function shift(): string
    {
        return '(' . $this->base . ' + (c.k - 1) * ' . $this->stride . ')';
    }

    private function offset(int $k): int
    {
        return $this->base + ($k - 1) * $this->stride;
    }

    /** @return array<string, string> column => data type */
    private function columns(string $table): array
    {
        $rows = $this->db->get_results($this->db->prepare(
            'SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
                . ' AND TABLE_NAME = %s AND EXTRA NOT LIKE %s ORDER BY ORDINAL_POSITION',
            $table,
            '%GENERATED%'
        ), ARRAY_A);
        $columns = [];
        foreach ($rows as $row) {
            $columns[(string) $row['COLUMN_NAME']] = strtolower((string) $row['DATA_TYPE']);
        }
        return $columns;
    }

    /** A WordPress user of its own as the owner of a copied account. */
    private function ownerFor(string $accountPublicId, string $prefix): int
    {
        $account = (int) $this->db->get_var($this->db->prepare(
            'SELECT id FROM %i WHERE public_id = %s',
            $prefix . 'accounts',
            $accountPublicId
        ));
        if ($account === $this->world->a->id) {
            return $this->world->a->user('owner');
        }
        $user = wp_insert_user([
            'user_login' => 'perf_' . strtolower($accountPublicId), 'user_pass' => wp_generate_password(),
            'user_email' => 'perf_' . strtolower($accountPublicId) . '@example.test', 'role' => 'rm_client',
        ]);
        self::assertIsInt($user);
        $this->db->query($this->db->prepare(
            "UPDATE %i SET user_id = %d WHERE account_id = %d AND role = 'owner'",
            $prefix . 'memberships',
            $user,
            $account
        ));
        return $user;
    }

    private function firstPublicId(string $table, int $account): string
    {
        return (string) $this->db->get_var($this->db->prepare(
            'SELECT public_id FROM %i WHERE account_id = %d ORDER BY id LIMIT 1',
            $table,
            $account
        ));
    }

    private function rowCounts(): string
    {
        $parts = [];
        foreach (['units', 'contracts', 'charges', 'transactions', 'allocations', 'receipts', 'expenses'] as $t) {
            $parts[] = $t . ' ' . number_format((int) $this->db->get_var(
                'SELECT COUNT(*) FROM ' . $this->db->prefix . 'rm_' . $t
            ));
        }
        return implode(', ', $parts);
    }

    /** @param array{public_id: string, unit: string, renter: string, contract: string, owner?: int} $account */
    private function call(int $user, array $account, string $path): int
    {
        wp_set_current_user($user);
        $path = strtr($path, [
            '{unit}' => $account['unit'], '{renter}' => $account['renter'], '{contract}' => $account['contract'],
        ]);
        [$path, $query] = array_pad(explode('?', $path, 2), 2, '');
        $request = new WP_REST_Request('GET', '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $account['public_id']);
        parse_str($query, $params);
        $request->set_query_params($params);
        $response = rest_do_request($request);
        return $response->get_status();
    }

    /**
     * @param array<string, mixed> $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function post(int $user, string $path, array $body, ?string $key = null): array
    {
        wp_set_current_user($user);
        $request = new WP_REST_Request('POST', '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        $request->set_header('Idempotency-Key', $key ?? bin2hex(random_bytes(8)));
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode((object) $body));
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }

    private function report(string $text): void
    {
        fwrite(STDERR, "\n" . $text . "\n");
        $file = getenv('RM_PERF_REPORT');
        if (is_string($file) && $file !== '') {
            file_put_contents($file, $text . "\n\n", FILE_APPEND);
        }
    }
}
