<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Reporting\Application\Dashboard;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;

/**
 * GET /dashboard (PLAN T10.1): key figures, what needs attention and six months of collected against expected, in
 * a fixed number of queries, for owners and managers of the account only.
 */
final class DashboardTest extends DatabaseTestCase
{
    private World $world;
    private DateTimeImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
        $this->world = new World($this->db);
        $this->today = new DateTimeImmutable('today', new DateTimeZone('Africa/Cairo'));
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testAnEmptyAccountShowsSixEmptyMonths(): void
    {
        [$status, $body] = $this->call($this->world->a->user('manager'), 'GET', '/dashboard');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        $data = $body['data'];
        self::assertSame($this->today->format('Y-m-d'), $data['today']);
        self::assertSame(0, $data['kpis']['units_total']);
        self::assertSame(['amount' => 0, 'currency' => 'EGP'], $data['kpis']['overdue']);
        self::assertSame([], $data['attention']);
        self::assertSame([], $data['overdue']);
        self::assertCount(6, $data['months']);
        self::assertSame($this->today->format('Y-m'), $data['months'][5]['month']);
        self::assertSame($this->today->modify('first day of -5 months')->format('Y-m'), $data['months'][0]['month']);
    }

    public function testRentersAndOutsidersAreRefused(): void
    {
        self::assertSame(403, $this->call($this->world->a->user('renter'), 'GET', '/dashboard')[0]);
        self::assertSame(401, $this->call(null, 'GET', '/dashboard')[0]);
    }

    public function testTheFiguresFollowTheLedger(): void
    {
        $owner = $this->world->a->user('owner');
        $renter = $this->renterRow($this->world->a->id, 'سارة');
        $start = $this->today->modify('first day of -3 months');
        $end = $this->today->modify('+40 days');
        $contract = $this->contract($renter, 'شقة 1', $start, $end);
        $this->call($owner, 'POST', '/units', ['name' => 'شقة فاضية', 'type' => 'apartment']);
        [$status, $body] = $this->call($owner, 'POST', '/payments', [
            'renter_id' => $renter, 'amount' => ['amount' => 1500000, 'currency' => 'EGP'],
            'received_on' => $this->today->format('Y-m-d'), 'method' => 'cash',
        ], 'dashboard-pay-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $this->submission($this->world->a->id, $renter);
        $this->maintenance($this->world->a->id, 'تسريب مياه');
        $this->outsiderData();

        [$status, $body] = $this->call($this->world->a->user('manager'), 'GET', '/dashboard');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        $data = $body['data'];
        $kpis = $data['kpis'];
        self::assertSame([2, 1, 1], [$kpis['units_total'], $kpis['units_rented'], $kpis['units_vacant']]);
        self::assertSame(500000, $kpis['collected_this_month']['amount'], 'The deposit is not income.');
        self::assertSame(1000000, $kpis['held_deposits']['amount']);
        self::assertSame(1, $kpis['pending_approvals']);

        $rents = $this->rentDueDates($contract);
        $overdue = array_values(array_filter($rents, fn (string $due): bool => $due < $this->today->format('Y-m-d')));
        $paidFirst = 1;
        self::assertSame((count($overdue) - $paidFirst) * 500000, $kpis['overdue']['amount']);
        self::assertCount(min(5, count($overdue) - $paidFirst), $data['overdue']);
        self::assertSame('سارة', $data['overdue'][0]['renter']['name']);
        self::assertSame('شقة 1', $data['overdue'][0]['unit']['name']);
        self::assertGreaterThan(0, $data['overdue'][0]['days_overdue']);

        $attention = array_column($data['attention'], 'count', 'kind');
        self::assertSame(1, $attention['approvals']);
        self::assertSame(1, $attention['expiring']);
        self::assertSame(1, $attention['maintenance']);
        self::assertSame(count($overdue) - $paidFirst, $attention['overdue']);
        self::assertArrayNotHasKey('expired', $attention);
        self::assertSame($contract, $data['expiring'][0]['contract']['id']);
        self::assertSame(40, $data['expiring'][0]['days_left']);
        self::assertSame('تسريب مياه', $data['maintenance'][0]['title']);

        $expected = [];
        foreach ($rents as $due) {
            $expected[substr($due, 0, 7)] = ($expected[substr($due, 0, 7)] ?? 0) + 500000;
        }
        foreach ($data['months'] as $month) {
            self::assertSame($expected[$month['month']] ?? 0, $month['expected']['amount'], $month['month']);
            $collected = $month['month'] === $this->today->format('Y-m') ? 500000 : 0;
            self::assertSame($collected, $month['collected']['amount'], $month['month']);
        }
    }

    public function testTheDashboardRunsInAtMostTenQueriesWhateverTheSize(): void
    {
        $small = $this->queries();
        for ($i = 0; $i < 4; ++$i) {
            $renter = $this->renterRow($this->world->a->id, 'مستأجر ' . $i);
            $start = $this->today->modify('first day of -8 months');
            $this->contract($renter, 'وحدة ' . $i, $start, $this->today->modify('+20 days'));
            $this->maintenance($this->world->a->id, 'طلب ' . $i);
        }
        $large = $this->queries();
        self::assertGreaterThanOrEqual(6, $small, "The counter sees the dashboard's own queries.");
        self::assertLessThanOrEqual(10, $small);
        self::assertSame($small, $large, 'The query count does not grow with the data.');
    }

    /** Statements the dashboard sends to MySQL, read from the session's own counter. */
    private function queries(): int
    {
        $root = (new ReflectionProperty(Kernel::class, 'container'))->getValue(Kernel::boot());
        self::assertInstanceOf(Container::class, $root);
        $scope = $root->scope(new AccountContext(
            $this->world->a->id,
            $this->world->a->user('owner'),
            $this->world->a->memberships['owner'],
            'owner',
            'user'
        ));
        $dashboard = $scope->get(Dashboard::class);
        self::assertInstanceOf(Dashboard::class, $dashboard);
        $before = (int) $this->db->get_var("SHOW SESSION STATUS LIKE 'Questions'", 1);
        $dashboard->show();
        $after = (int) $this->db->get_var("SHOW SESSION STATUS LIKE 'Questions'", 1);
        return $after - $before - 1;
    }

    /** Account B's unit, overdue charge and maintenance request, which account A never sees. */
    private function outsiderData(): void
    {
        $b = $this->world->b->id;
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_units', [
            'account_id' => $b, 'public_id' => $this->ulid(), 'name' => 'وحدة غريبة', 'type' => 'apartment',
            'availability_flag' => 'available', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $renter = $this->renterRow($b, 'غريب');
        $this->db->insert($this->db->prefix . 'rm_charges', [
            'account_id' => $b, 'public_id' => $this->ulid(), 'renter_id' => $this->renterId($renter),
            'type' => 'other', 'status' => 'open', 'due_date' => '2020-01-01', 'amount' => 999900,
            'currency' => 'EGP', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->maintenance($b, 'طلب غريب');
        $this->submission($b, $renter);
    }

    /** @return list<string> due dates of the contract's rent charges */
    private function rentDueDates(string $contract): array
    {
        return array_map('strval', $this->db->get_col($this->db->prepare(
            'SELECT c.due_date FROM %i c JOIN %i k ON k.id = c.contract_id WHERE k.public_id = %s AND c.type = %s'
                . ' ORDER BY c.due_date',
            $this->db->prefix . 'rm_charges',
            $this->db->prefix . 'rm_contracts',
            $contract,
            'rent'
        )));
    }

    private function contract(string $renter, string $unit, DateTimeImmutable $start, DateTimeImmutable $end): string
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'POST', '/units', ['name' => $unit, 'type' => 'apartment']);
        [$status, $body] = $this->call($owner, 'POST', '/contracts', [
            'unit_id' => $body['data']['id'], 'renter_id' => $renter, 'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'), 'rent' => ['amount' => 500000, 'currency' => 'EGP'],
            'frequency' => 1, 'grace_days' => 0, 'deposit' => ['amount' => 1000000, 'currency' => 'EGP'],
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $id = $body['data']['id'];
        [$status, $body] = $this->call($owner, 'POST', '/contracts/' . $id . '/activate', [], 'activate-' . $id);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        return $id;
    }

    private function submission(int $account, string $renter): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_payment_submissions', [
            'account_id' => $account, 'public_id' => $this->ulid(), 'renter_id' => $this->renterId($renter),
            'status' => 'pending', 'claimed_amount' => 500000, 'currency' => 'EGP',
            'paid_on' => $this->today->format('Y-m-d'), 'method' => 'instapay', 'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function maintenance(int $account, string $title): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $unit = (int) $this->db->get_var($this->db->prepare(
            'SELECT id FROM %i WHERE account_id = %d ORDER BY id LIMIT 1',
            $this->db->prefix . 'rm_units',
            $account
        ));
        $this->db->insert($this->db->prefix . 'rm_maintenance_requests', [
            'account_id' => $account, 'public_id' => $this->ulid(), 'unit_id' => $unit, 'title' => $title,
            'status' => 'open', 'reporter_type' => 'staff', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function renterRow(int $account, string $name): string
    {
        $publicId = $this->ulid();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_renters', [
            'account_id' => $account, 'public_id' => $publicId, 'party_type' => 'individual',
            'full_name' => $name, 'mobile' => '+2010' . random_int(10000000, 99999999),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        return $publicId;
    }

    private function renterId(string $publicId): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT id FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_renters',
            $publicId
        ));
    }

    private function ulid(): string
    {
        return strtoupper(substr(bin2hex(random_bytes(13)), 0, 26));
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(?int $user, string $method, string $path, ?array $body = null, ?string $key = null): array
    {
        wp_set_current_user($user ?? 0);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        if ($key !== null) {
            $request->set_header('Idempotency-Key', $key);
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
