<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Jobs\JobRunner;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Outbox\DueEvents;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Activity\Application\ActivityRebuild;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\TestAccount;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;

/**
 * Activity timelines (PLAN T8.4, DOMAIN §18): outbox events land on the unit, renter and contract they name, once
 * each; staff read them per account, renters do not; `wp rm activity:rebuild` gives the same timelines back.
 */
final class ActivityTest extends DatabaseTestCase
{
    private World $world;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
        $this->world = new World($this->db);
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testEventsBuildEachTimelineOnceAndARebuildGivesTheSameTimelines(): void
    {
        $owner = $this->world->a->user('owner');
        $manager = $this->world->a->user('manager');
        $renter = strtoupper(substr(bin2hex(random_bytes(13)), 0, 26));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_renters', [
            'account_id' => $this->world->a->id, 'public_id' => $renter, 'party_type' => 'individual',
            'full_name' => 'منى', 'mobile' => '+2010' . random_int(10000000, 99999999),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        [$status, $body] = $this->call($owner, 'POST', '/units', ['name' => 'شقة 4', 'type' => 'apartment']);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $unit = (string) $body['data']['id'];
        [$status, $body] = $this->call($owner, 'POST', '/contracts', [
            'unit_id' => $unit, 'renter_id' => $renter, 'start_date' => self::day(-10), 'end_date' => self::day(300),
            'rent' => ['amount' => 500000, 'currency' => 'EGP'], 'frequency' => 1,
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $contract = (string) $body['data']['id'];
        [$status] = $this->call($owner, 'POST', '/contracts/' . $contract . '/activate', [], [], 'activate');
        self::assertSame(200, $status);
        $this->deliver();
        [$status, $body] = $this->call($manager, 'POST', '/payments', [
            'renter_id' => $renter, 'amount' => ['amount' => 200000, 'currency' => 'EGP'],
            'received_on' => self::day(0), 'method' => 'cash',
        ], [], 'payment');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $payment = (string) $body['data']['id'];
        $this->deliver();
        [$status, $body] = $this->call($manager, 'POST', '/expenses', [
            'unit_id' => $unit, 'spent_on' => self::day(0), 'category' => 'electricity',
            'amount' => ['amount' => 35000, 'currency' => 'EGP'], 'method' => 'cash', 'responsibility' => 'owner',
        ], [], 'expense');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $this->deliver();
        $this->deliver();

        $timeline = $this->timeline($manager, 'unit', $unit);
        self::assertSame(
            ['expense_recorded', 'payment_recorded', 'contract_activated'],
            array_column($timeline, 'type')
        );
        self::assertSame(
            ['transaction_id' => $payment, 'amount' => 200000, 'currency' => 'EGP'],
            $timeline[1]['data']
        );
        self::assertSame($contract, $timeline[2]['data']['contract_id']);
        self::assertSame(
            ['payment_recorded', 'contract_activated'],
            array_column($this->timeline($owner, 'renter', $renter), 'type')
        );
        self::assertSame(
            ['payment_recorded', 'contract_activated'],
            array_column($this->timeline($owner, 'contract', $contract), 'type')
        );

        [$status, $body] = $this->call($this->world->a->user('renter'), 'GET', '/activity', null, [
            'scope' => 'unit', 'id' => $unit,
        ]);
        self::assertSame([403, 'permission_denied'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($this->world->b->user('owner'), 'GET', '/activity', null, [
            'scope' => 'unit', 'id' => $unit,
        ], null, $this->world->b);
        self::assertSame([200, 0, []], [$status, $body['meta']['total'], $body['data']]);
        [$status, $body] = $this->call($owner, 'GET', '/activity', null, ['scope' => 'building', 'id' => $unit]);
        self::assertSame([400, 'validation_failed'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($owner, 'GET', '/activity', null, ['scope' => 'unit', 'id' => 'nope']);
        self::assertSame([400, 'validation_failed'], [$status, $body['error']['code']]);

        $table = $this->db->prefix . 'rm_activity';
        $rows = (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d',
            $table,
            $this->world->a->id
        ));
        self::assertSame(7, $rows, 'Contract and payment on three timelines, the expense on one.');
        $this->db->query($this->db->prepare('DELETE FROM %i WHERE account_id = %d', $table, $this->world->a->id));
        self::assertSame([], $this->timeline($manager, 'unit', $unit));
        self::assertGreaterThanOrEqual(3, $this->rebuild());
        self::assertSame($timeline, $this->timeline($manager, 'unit', $unit));
        $this->rebuild();
        self::assertSame($rows, (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d',
            $table,
            $this->world->a->id
        )), 'A second rebuild changes nothing.');
    }

    /** @return list<array<string, mixed>> */
    private function timeline(int $user, string $scope, string $id): array
    {
        [$status, $body] = $this->call($user, 'GET', '/activity', null, ['scope' => $scope, 'id' => $id]);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertIsArray($body['data']);
        /** @var list<array<string, mixed>> $data */
        $data = $body['data'];
        return $data;
    }

    private function rebuild(): int
    {
        $scope = $this->root()->scope(new AccountContext($this->world->a->id, null, null, 'system', 'job'));
        $rebuild = $scope->get(ActivityRebuild::class);
        self::assertInstanceOf(ActivityRebuild::class, $rebuild);
        return $rebuild->run();
    }

    private function deliver(): void
    {
        $root = $this->root();
        $due = $root->get(DueEvents::class);
        self::assertInstanceOf(DueEvents::class, $due);
        $runner = new JobRunner($root);
        foreach ($due->nextBatch() as $job) {
            $runner->run($job);
        }
    }

    private static function day(int $offset): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Africa/Cairo')))
            ->modify(($offset < 0 ? '' : '+') . $offset . ' days')
            ->format('Y-m-d');
    }

    private function root(): Container
    {
        $kernel = Kernel::boot();
        $container = (new ReflectionProperty(Kernel::class, 'container'))->getValue($kernel);
        self::assertInstanceOf(Container::class, $container);
        return $container;
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $query
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(
        int $user,
        string $method,
        string $path,
        ?array $body = null,
        array $query = [],
        ?string $key = null,
        ?TestAccount $account = null
    ): array {
        wp_set_current_user($user);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', ($account ?? $this->world->a)->publicId);
        $request->set_query_params($query);
        if ($key !== null) {
            $request->set_header('Idempotency-Key', 'activity-test-' . $key);
        }
        if ($body !== null) {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode((object) $body));
        }
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }
}
