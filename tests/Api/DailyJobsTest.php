<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Jobs\DailyScheduler;
use RentalManager\Kernel\Jobs\JobRunner;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Migrations\SchemaGate;
use RentalManager\Kernel\Outbox\DueEvents;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;

/**
 * The daily jobs (PLAN T8.3): late fees, rent and contract reminders and the owner's overdue digest, run once per
 * account-local day. Running them again for the same day, even after its marker is gone, adds nothing.
 */
final class DailyJobsTest extends DatabaseTestCase
{
    private World $world;
    private string $renter;
    private int $renterId;
    /** @var list<array<string, mixed>> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
        add_filter('pre_wp_mail', [$this, 'capture'], 10, 2);
        $this->world = new World($this->db);
        $this->renter = strtoupper(substr(bin2hex(random_bytes(13)), 0, 26));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_renters', [
            'account_id' => $this->world->a->id, 'public_id' => $this->renter, 'party_type' => 'individual',
            'full_name' => 'منى', 'mobile' => '+2010' . random_int(10000000, 99999999),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->renterId = (int) $this->db->insert_id;
        $this->db->update(
            $this->db->prefix . 'rm_memberships',
            ['renter_id' => $this->renterId],
            ['id' => $this->world->a->memberships['renter']]
        );
    }

    protected function tearDown(): void
    {
        remove_filter('pre_wp_mail', [$this, 'capture']);
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    /** @param array<string, mixed> $mail */
    public function capture(mixed $short, array $mail): bool
    {
        $this->mails[] = $mail;
        return true;
    }

    public function testDailyJobsRunOncePerDayAndARerunAddsNothing(): void
    {
        // Rent due yesterday with no grace days: overdue from today, so it gets a 5% late fee and a reminder.
        $contract = $this->contract('شقة 1', self::day(-1), self::day(30));
        $source = $this->db->get_row($this->db->prepare(
            "SELECT id, amount FROM %i WHERE account_id = %d AND type = 'rent' AND due_date = %s",
            $this->db->prefix . 'rm_charges',
            $this->world->a->id,
            self::day(-1)
        ), ARRAY_A);
        self::assertIsArray($source);
        $this->rent($contract, self::day(3));
        $this->rent($contract, self::day(0));
        $this->expiredContract();

        $scheduler = new DailyScheduler($this->root(), new SchemaGate(dirname(__DIR__, 2) . '/rental-manager.php'));
        self::assertSame(4, $scheduler->runAccount($this->world->a->id));
        self::assertSame(0, $scheduler->runAccount($this->world->a->id), 'Each job runs once per local day.');
        $this->deliver();
        $this->assertOnce((int) $source['id'], (int) round((int) $source['amount'] * 0.05));

        $this->db->query($this->db->prepare(
            'DELETE FROM %i WHERE account_id = %d',
            $this->db->prefix . 'rm_job_runs',
            $this->world->a->id
        ));
        self::assertSame(4, $scheduler->runAccount($this->world->a->id));
        $this->deliver();
        $this->assertOnce((int) $source['id'], (int) round((int) $source['amount'] * 0.05));
    }

    private function assertOnce(int $sourceId, int $fee): void
    {
        $fees = $this->db->get_results($this->db->prepare(
            "SELECT amount, due_date, grace_days, status FROM %i WHERE account_id = %d AND type = 'late_fee' "
                . 'AND source_charge_id = %d AND late_fee_stage = 1',
            $this->db->prefix . 'rm_charges',
            $this->world->a->id,
            $sourceId
        ), ARRAY_A);
        self::assertSame([[
            'amount' => (string) $fee, 'due_date' => self::day(0), 'grace_days' => '0', 'status' => 'open',
        ]], $fees);
        self::assertSame(1, $this->charges("type = 'late_fee'"));

        [, $body] = $this->call($this->world->a->user('renter'), 'GET', '/notifications');
        $types = array_count_values(array_column($body['data'], 'type'));
        ksort($types);
        self::assertSame([
            'contract_expired' => 1, 'contract_expiring' => 1, 'rent_due_soon' => 1, 'rent_due_today' => 1,
            'rent_overdue' => 1,
        ], $types);
        [, $body] = $this->call($this->world->a->user('owner'), 'GET', '/notifications');
        $types = array_count_values(array_column($body['data'], 'type'));
        ksort($types);
        self::assertSame(['contract_expired' => 1, 'contract_expiring' => 1, 'rent_overdue_digest' => 1], $types);
        $digest = array_values(array_filter(
            $body['data'],
            static fn (array $row): bool => $row['type'] === 'rent_overdue_digest'
        ))[0];
        self::assertSame(['count' => 1], $digest['data']);

        $digests = array_values(array_filter(
            $this->mails,
            static fn (array $mail): bool => $mail['subject'] === 'دفعات إيجار متأخرة'
        ));
        self::assertCount(2, $digests, 'The owner and the manager each get one digest email.');
        self::assertCount(2, $this->mails, 'Reminders and contract notices are not emailed.');
        self::assertStringContainsString('التي أصبحت متأخرة اليوم: 1', (string) $digests[0]['message']);
    }

    private function charges(string $where): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d AND ' . $where,
            $this->db->prefix . 'rm_charges',
            $this->world->a->id
        ));
    }

    /** An active contract created through the API with a 5% late fee and no grace days; returns its row id. */
    private function contract(string $unitName, string $start, string $end): int
    {
        $owner = $this->world->a->user('owner');
        [$status, $body] = $this->call($owner, 'POST', '/units', ['name' => $unitName, 'type' => 'apartment']);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        [$status, $body] = $this->call($owner, 'POST', '/contracts', [
            'unit_id' => $body['data']['id'], 'renter_id' => $this->renter, 'start_date' => $start,
            'end_date' => $end, 'rent' => ['amount' => 500000, 'currency' => 'EGP'], 'frequency' => 1,
            'deposit' => ['amount' => 1000000, 'currency' => 'EGP'], 'grace_days' => 0,
            'late_fee_type' => 'percent', 'late_fee_value' => 500,
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $id = $body['data']['id'];
        [$status] = $this->call($owner, 'POST', '/contracts/' . $id . '/activate', [], [], 'activate-' . $id);
        self::assertSame(200, $status);
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT id FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_contracts',
            $id
        ));
    }

    /** A rent charge with no period on the contract, due on the given day. */
    private function rent(int $contract, string $due): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_charges', [
            'public_id' => strtoupper(substr(bin2hex(random_bytes(13)), 0, 26)),
            'account_id' => $this->world->a->id, 'contract_id' => $contract, 'renter_id' => $this->renterId,
            'type' => 'rent', 'status' => 'open', 'due_date' => $due, 'grace_days' => 0, 'amount' => 500000,
            'currency' => 'EGP', 'paid_amount_cache' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    /** An active contract whose end date was yesterday and that nobody closed yet. */
    private function expiredContract(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_contracts', [
            'public_id' => strtoupper(substr(bin2hex(random_bytes(13)), 0, 26)),
            'account_id' => $this->world->a->id, 'unit_id' => 999999, 'renter_id' => $this->renterId,
            'status' => 'active', 'start_date' => self::day(-365), 'end_date' => self::day(-1),
            'rent_amount' => 500000, 'currency' => 'EGP', 'frequency' => 1, 'late_fee_type' => 'none',
            'increase_type' => 'none', 'created_at' => $now, 'updated_at' => $now,
        ]);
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

    private function root(): Container
    {
        $container = (new ReflectionProperty(Kernel::class, 'container'))->getValue(Kernel::boot());
        self::assertInstanceOf(Container::class, $container);
        return $container;
    }

    private static function day(int $offset): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Africa/Cairo')))
            ->modify(($offset < 0 ? '' : '+') . $offset . ' days')
            ->format('Y-m-d');
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $query
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(
        ?int $user,
        string $method,
        string $path,
        ?array $body = null,
        array $query = [],
        ?string $key = null
    ): array {
        wp_set_current_user($user ?? 0);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        $request->set_query_params($query);
        if ($key !== null) {
            $request->set_header('Idempotency-Key', 'daily-jobs-test-' . $key);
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
