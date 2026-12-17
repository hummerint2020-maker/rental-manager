<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\After;
use RentalManager\Kernel\Audit\AuditServices;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Clock\FrozenClock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Health\ErrorLog;
use RentalManager\Kernel\Http\HttpServices;
use RentalManager\Kernel\Http\IdempotencyStore;
use RentalManager\Kernel\Http\RateLimit;
use RentalManager\Kernel\Http\RateLimiter;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Http\RouteAuthorizer;
use RentalManager\Kernel\Http\Router;
use RentalManager\Kernel\Migrations\FailureState;
use RentalManager\Kernel\Migrations\MigrationCatalog;
use RentalManager\Kernel\Migrations\MigrationSession;
use RentalManager\Kernel\Migrations\SchemaGate;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Tests\Support\CommittedDatabaseTestCase;
use RentalManager\Tests\Support\Http\AccountProbeController;
use RentalManager\Tests\Support\Http\ProbeAuthorizer;
use RentalManager\Tests\Support\Http\PublicProbeController;
use WP_REST_Request;
use WP_REST_Response;

final class RouterTest extends CommittedDatabaseTestCase
{
    private Connection $connection;
    private string $keys;
    private string $limits;
    private int $user;
    private string $errorLog;
    private string|false $previousErrorLog;

    protected function prepareCommittedFixtures(): void
    {
        $this->connection = new Connection($this->db);
        $this->keys = $this->ownedTable('idempotency_keys');
        $this->limits = $this->ownedTable('rate_limits');
        $catalog = MigrationCatalog::load(dirname(__DIR__, 2) . '/migrations');
        $session = new MigrationSession($this->db, $this->migrationPrefix());
        foreach (['0004_create_idempotency_keys', '0005_create_rate_limits'] as $name) {
            $migration = $catalog[$name];
            $session->withLock(static fn () => $migration->up($session->schema()));
        }
        $this->trackOption(SchemaGate::VERSION_OPTION);
        $this->trackOption(FailureState::OPTION);
        $gate = new SchemaGate(dirname(__DIR__, 2) . '/rental-manager.php');
        update_option(SchemaGate::VERSION_OPTION, $gate->version());
        delete_option(FailureState::OPTION);
        $this->user = $this->createOwnedUser();
        AccountProbeController::$executions = 0;
        $this->errorLog = (string) tempnam(sys_get_temp_dir(), 'rm-router-log');
        $this->previousErrorLog = ini_set('error_log', $this->errorLog);

        $connection = $this->connection;
        $keys = $this->keys;
        $limits = $this->limits;
        $clock = new FrozenClock(new DateTimeImmutable('2026-12-01T10:00:30Z'));
        $root = new Container();
        AuditServices::register($root);
        HttpServices::register($root);
        $root->set(Clock::class, $clock);
        $root->set(Connection::class, $connection);
        $root->set(RouteAuthorizer::class, new ProbeAuthorizer());
        $root->factory(
            RateLimiter::class,
            static fn (): RateLimiter => new RateLimiter($connection, $limits, $clock)
        );
        $root->factory(IdempotencyStore::class, static function (Container $scope) use ($connection, $keys) {
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            return new IdempotencyStore($connection, $context, $keys);
        }, Lifetime::Scoped);
        $root->set(AccountProbeController::class, AccountProbeController::class, Lifetime::Scoped);

        $router = new Router($root, $gate);
        $account = AccountProbeController::class;
        $router->add(new Route('GET', '/probe-ping', PublicProbeController::class, 'ping', public: true));
        $router->add(new Route(
            'GET',
            '/probe-limited',
            PublicProbeController::class,
            'ping',
            public: true,
            rateLimit: new RateLimit(2, 60)
        ));
        $router->add(new Route('GET', '/probes', $account, 'list', 'probes.view'));
        $router->add(new Route('GET', '/probes/(?P<id>[^/]+)', $account, 'show', 'probes.view'));
        $router->add(new Route('POST', '/probes', $account, 'create', 'probes.create', idempotent: true));
        $router->add(new Route('POST', '/probes/rule', $account, 'rule', 'probes.create'));
        $router->add(new Route('POST', '/probes/conflict', $account, 'conflict', 'probes.create'));
        $router->add(new Route('POST', '/probes/crash', $account, 'crash', 'probes.create'));
        $router->add(new Route('GET', '/probes-forbidden', $account, 'list', 'probe.forbidden'));
        $GLOBALS['wp_rest_server'] = null;
        add_action('rest_api_init', [$router, 'registerRoutes']);
        rest_get_server();
    }

    #[After]
    public function restoreRestServerAndErrorLog(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        ini_set('error_log', $this->previousErrorLog === false ? '' : $this->previousErrorLog);
        @unlink($this->errorLog);
    }

    public function testPublicRouteUsesTheSuccessEnvelopeAndNoStoreHeaders(): void
    {
        $response = $this->call('GET', '/probe-ping');
        self::assertSame(200, $response->get_status());
        $data = $response->get_data();
        self::assertTrue($data['data']['pong']);
        self::assertEquals((object) [], $data['meta']);
        $headers = $response->get_headers();
        self::assertSame('private, no-store', $headers['Cache-Control']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/D', $headers['X-Request-Id']);
        self::assertSame($headers['X-Request-Id'], $data['data']['request_id']);
    }

    public function testAuthenticationAccountAndPermissionFailuresUseTheErrorEnvelope(): void
    {
        $anonymous = $this->call('GET', '/probes', account: ProbeAuthorizer::ACCOUNT, user: 0);
        $this->assertError($anonymous, 401, 'authentication_required');

        $foreign = $this->call('GET', '/probes', account: '01JCCCCCCCCCCCCCCCCCCCCCCC');
        $this->assertError($foreign, 404, 'account_not_found');
        $missing = $this->call('GET', '/probes', account: null);
        $this->assertError($missing, 404, 'account_not_found');

        $this->assertError($this->call('GET', '/probes-forbidden'), 403, 'permission_denied');
    }

    public function testListsPaginateAndOnlyAcceptWhitelistedFiltersAndSorts(): void
    {
        $response = $this->call('GET', '/probes', [
            'page' => '2', 'per_page' => '10', 'filter' => ['status' => 'open'],
        ]);
        self::assertSame(200, $response->get_status());
        $body = $response->get_data();
        self::assertEquals((object) ['page' => 2, 'per_page' => 10, 'total' => 1], (object) $body['meta']);
        self::assertSame(7, $body['data'][0]['account']);
        self::assertEquals((object) ['status' => 'open'], $body['data'][0]['filters']);
        self::assertSame('-created_at', $body['data'][0]['sort']);

        $invalid = $this->call('GET', '/probes', [
            'per_page' => '101', 'sort' => 'name', 'filter' => ['status' => 'void', 'owner' => 'x'],
        ]);
        $this->assertError($invalid, 400, 'validation_failed');
        self::assertEquals((object) [
            'fields' => [
                'filter.owner' => 'not_allowed', 'filter.status' => 'not_allowed', 'per_page' => 'too_large',
                'sort' => 'not_allowed',
            ],
        ], $invalid->get_data()['error']['details']);
    }

    public function testAccountIdIsNeverAcceptedFromQueryOrBody(): void
    {
        $this->assertError($this->call('GET', '/probes', ['account_id' => '8']), 400, 'account_id_not_allowed');
        $body = ['name' => 'x', 'meta' => ['account_id' => 8]];
        $response = $this->call('POST', '/probes', body: $body, idempotencyKey: 'key-account-1');
        $this->assertError($response, 400, 'account_id_not_allowed');
        self::assertSame(0, AccountProbeController::$executions);
    }

    public function testDomainExceptionsMapToStatusCodes(): void
    {
        $this->assertError($this->call('GET', '/probes/not-a-ulid'), 404, 'not_found');
        $this->assertError($this->call('GET', '/probes/01JDDDDDDDDDDDDDDDDDDDDDDD'), 404, 'not_found');
        self::assertSame(200, $this->call('GET', '/probes/' . AccountProbeController::KNOWN_ID)->get_status());

        $rule = $this->call('POST', '/probes/rule');
        $this->assertError($rule, 422, 'probe_rule');
        self::assertEquals((object) ['limit' => 3], $rule->get_data()['error']['details']);
        $this->assertError($this->call('POST', '/probes/conflict'), 409, 'probe_conflict');

        $crash = $this->call('POST', '/probes/crash');
        $this->assertError($crash, 500, 'internal_error');
        self::assertStringNotContainsString('secret', (string) wp_json_encode($crash->get_data()));
        self::assertStringContainsString('secret internal detail', (string) file_get_contents($this->errorLog));
        $requestId = (string) $crash->get_data()['error']['request_id'];
        $table = $this->db->prefix . ErrorLog::TABLE;
        $logged = $this->db->get_row($this->db->prepare(
            'SELECT source, method, route, status, error_class, message FROM %i WHERE request_id = %s',
            $table,
            $requestId
        ), ARRAY_A);
        // The router's test runs on committed tables, so remove the row it wrote.
        $this->db->query($this->db->prepare('DELETE FROM %i WHERE request_id = %s', $table, $requestId));
        self::assertIsArray($logged);
        self::assertSame(['rest', 'POST', '/probes/crash', '500'], [$logged['source'], $logged['method'],
            $logged['route'], $logged['status']]);
        self::assertStringContainsString('secret internal detail', (string) $logged['message']);
        self::assertSame(0, (int) $this->db->get_var($this->db->prepare(
            "SELECT COUNT(*) FROM %i WHERE route = '/probes/rule' OR route = '/probes/conflict'",
            $table
        )));
    }

    public function testIdempotentReplayRunsTheHandlerOnce(): void
    {
        $body = ['name' => 'Rent', 'amount' => ['amount' => 120000, 'currency' => 'EGP']];
        $first = $this->call('POST', '/probes', body: $body, idempotencyKey: 'key-replay-0001');
        self::assertSame(201, $first->get_status());
        self::assertSame(1, $first->get_data()['data']['execution']);

        // Same key and same body in another key order: the stored response comes back unchanged.
        $reordered = ['amount' => ['currency' => 'EGP', 'amount' => 120000], 'name' => 'Rent'];
        $replay = $this->call('POST', '/probes', body: $reordered, idempotencyKey: 'key-replay-0001');
        self::assertSame(201, $replay->get_status());
        self::assertSame('true', $replay->get_headers()['Idempotent-Replayed']);
        self::assertSame(wp_json_encode($first->get_data()), wp_json_encode($replay->get_data()));
        self::assertSame(1, AccountProbeController::$executions);

        $changed = ['name' => 'Other'] + $body;
        $reused = $this->call('POST', '/probes', body: $changed, idempotencyKey: 'key-replay-0001');
        $this->assertError($reused, 409, 'idempotency_key_reused');
        self::assertSame(1, AccountProbeController::$executions);

        $other = $this->createOwnedUser();
        $second = $this->call('POST', '/probes', body: $body, idempotencyKey: 'key-replay-0001', user: $other);
        self::assertSame(201, $second->get_status());
        self::assertSame(2, AccountProbeController::$executions);
        self::assertSame('2', $this->keyRows());
    }

    public function testIdempotencyKeyIsRequiredAndFailedRequestsReleaseIt(): void
    {
        $body = ['name' => 'Rent', 'amount' => ['amount' => 5, 'currency' => 'EGP']];
        $this->assertError($this->call('POST', '/probes', body: $body), 400, 'idempotency_key_required');
        $short = $this->call('POST', '/probes', body: $body, idempotencyKey: 'short');
        $this->assertError($short, 400, 'idempotency_key_required');

        $broken = ['name' => 'Rent', 'amount' => 5.5];
        $invalid = $this->call('POST', '/probes', body: $broken, idempotencyKey: 'key-release-01');
        $this->assertError($invalid, 400, 'validation_failed');
        self::assertEquals((object) ['fields' => ['amount' => 'invalid']], $invalid->get_data()['error']['details']);
        self::assertSame('0', $this->keyRows());

        $retry = $this->call('POST', '/probes', body: $body, idempotencyKey: 'key-release-01');
        self::assertSame(201, $retry->get_status());
    }

    public function testUnfinishedClaimAnswersConflictInsteadOfRunningAgain(): void
    {
        $body = ['name' => 'Rent', 'amount' => ['amount' => 5, 'currency' => 'EGP']];
        $first = $this->call('POST', '/probes', body: $body, idempotencyKey: 'key-progress-1');
        self::assertSame(201, $first->get_status());
        $this->connection->execute(
            "UPDATE %i SET state = 'processing' WHERE account_id = %d",
            $this->keys,
            7
        );
        $this->assertError(
            $this->call('POST', '/probes', body: $body, idempotencyKey: 'key-progress-1'),
            409,
            'idempotency_in_progress'
        );
        self::assertSame(1, AccountProbeController::$executions);
    }

    public function testSchemaGateAnswers503WithRetryAfter(): void
    {
        update_option(SchemaGate::VERSION_OPTION, '0.0.1');
        $response = $this->call('GET', '/probe-ping');
        $this->assertError($response, 503, 'schema_unavailable');
        self::assertSame('60', $response->get_headers()['Retry-After']);
        self::assertSame('private, no-store', $response->get_headers()['Cache-Control']);
    }

    public function testRateLimitAnswers429WithRetryAfter(): void
    {
        self::assertSame(200, $this->call('GET', '/probe-limited', user: 0)->get_status());
        self::assertSame(200, $this->call('GET', '/probe-limited', user: 0)->get_status());
        $limited = $this->call('GET', '/probe-limited', user: 0);
        $this->assertError($limited, 429, 'rate_limited');
        self::assertSame('30', $limited->get_headers()['Retry-After']);
        // Another caller has its own bucket.
        self::assertSame(200, $this->call('GET', '/probe-limited')->get_status());
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     */
    private function call(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        ?string $idempotencyKey = null,
        ?string $account = ProbeAuthorizer::ACCOUNT,
        ?int $user = null
    ): WP_REST_Response {
        wp_set_current_user($user ?? $this->user);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_query_params($query);
        if ($body !== null) {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode($body));
        }
        if ($account !== null) {
            $request->set_header('X-RM-Account', $account);
        }
        if ($idempotencyKey !== null) {
            $request->set_header('Idempotency-Key', $idempotencyKey);
        }
        return rest_do_request($request);
    }

    private function keyRows(): ?string
    {
        return $this->connection->fetchValue('SELECT COUNT(*) FROM %i WHERE account_id = %d', $this->keys, 7);
    }

    private function assertError(WP_REST_Response $response, int $status, string $code): void
    {
        self::assertSame($status, $response->get_status(), (string) wp_json_encode($response->get_data()));
        $error = $response->get_data()['error'];
        self::assertSame($code, $error['code']);
        self::assertIsString($error['message']);
        self::assertNotSame('', $error['message']);
        self::assertSame($response->get_headers()['X-Request-Id'], $error['request_id']);
        self::assertSame('private, no-store', $response->get_headers()['Cache-Control']);
    }
}
