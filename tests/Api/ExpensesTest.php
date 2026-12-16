<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\Files\SampleFiles;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;

/**
 * Expenses on a unit (PLAN T7.2, DOMAIN §14): an expense the renter is responsible for becomes exactly one charge
 * on the active contract, an edit re-bills an unpaid charge, a paid one blocks deletion, and invoices attach.
 */
final class ExpensesTest extends DatabaseTestCase
{
    private World $world;
    private string $renter;
    private string $today;
    /** @var list<string> */
    private array $temporary = [];

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
        add_filter('rm_is_uploaded_file', '__return_true');
        $this->world = new World($this->db);
        $this->renter = $this->renterRow('منى');
        $this->today = (new DateTimeImmutable('now', new DateTimeZone('Africa/Cairo')))->format('Y-m-d');
    }

    protected function tearDown(): void
    {
        $storage = $this->root()->get(StorageInterface::class);
        self::assertInstanceOf(StorageInterface::class, $storage);
        foreach (
            (array) $this->db->get_col($this->db->prepare('SELECT storage_key FROM %i', $this->db->prefix
                . 'rm_documents')) as $key
        ) {
            $storage->delete((string) $key);
        }
        foreach ($this->temporary as $path) {
            @unlink($path);
        }
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testARenterExpenseBillsOnceAndAnEditRebillsTheUnpaidCharge(): void
    {
        $manager = $this->world->a->user('manager');
        [$unit, $contract] = $this->contract('شقة 1');
        $spent = $this->daysAgo(10);
        $invoice = $this->invoice($manager);

        [$status, $body] = $this->call($manager, 'POST', '/expenses', [
            'unit_id' => $unit, 'spent_on' => $spent, 'category' => 'electricity', 'amount' => $this->egp(35000),
            'supplier' => 'شركة الكهرباء', 'method' => 'cash', 'note' => 'فاتورة نوفمبر',
            'responsibility' => 'renter', 'document_id' => $invoice,
        ], [], 'expense-create-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $expense = $body['data']['id'];
        self::assertSame(['utility', 'open', 35000, 0], [
            $body['data']['charge']['type'], $body['data']['charge']['status'],
            $body['data']['charge']['amount']['amount'], $body['data']['charge']['paid']['amount'],
        ]);
        self::assertSame([[$invoice, 'expense_invoice']], array_map(
            static fn (array $document): array => [$document['id'], $document['type']],
            $body['data']['documents']
        ));
        self::assertSame($contract, $this->db->get_var($this->db->prepare(
            'SELECT c.public_id FROM %i ch JOIN %i c ON c.id = ch.contract_id WHERE ch.public_id = %s',
            $this->db->prefix . 'rm_charges',
            $this->db->prefix . 'rm_contracts',
            $body['data']['charge']['id']
        )));
        [$status] = $this->call($manager, 'POST', '/expenses', [
            'unit_id' => $unit, 'spent_on' => $spent, 'category' => 'electricity', 'amount' => $this->egp(35000),
            'supplier' => 'شركة الكهرباء', 'method' => 'cash', 'note' => 'فاتورة نوفمبر',
            'responsibility' => 'renter', 'document_id' => $invoice,
        ], [], 'expense-create-1');
        self::assertSame(201, $status, 'A repeated request is answered once.');
        self::assertSame(1, $this->rowsWhere('rm_charges', "type = 'utility'"));
        self::assertSame(1, $this->rowsWhere('rm_expenses', '1 = 1'));
        $first = $this->chargeRow("type = 'utility'");

        [$status, $body] = $this->call($manager, 'PUT', '/expenses/' . $expense, [
            'unit_id' => $unit, 'spent_on' => $spent, 'category' => 'electricity', 'amount' => $this->egp(40000),
            'responsibility' => 'renter',
        ], [], 'expense-edit-1');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame(40000, $body['data']['charge']['amount']['amount']);
        self::assertSame('cancelled', $this->chargeStatus($first));
        self::assertSame(1, $this->rowsWhere('rm_charges', "type = 'utility' AND status = 'open'"));

        [$status, $body] = $this->call($manager, 'PUT', '/expenses/' . $expense, [
            'unit_id' => $unit, 'spent_on' => $spent, 'category' => 'electricity', 'amount' => $this->egp(40000),
            'supplier' => 'شركة أخرى', 'responsibility' => 'renter',
        ], [], 'expense-edit-2');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame(1, $this->rowsWhere('rm_charges', "type = 'utility' AND status = 'open'"));
        self::assertSame(2, $this->rowsWhere('rm_charges', "type = 'utility'"), 'A supplier change does not re-bill.');

        [$status, $body] = $this->call($manager, 'PUT', '/expenses/' . $expense, [
            'unit_id' => $unit, 'spent_on' => $spent, 'category' => 'electricity', 'amount' => $this->egp(40000),
            'responsibility' => 'owner',
        ], [], 'expense-edit-3');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertNull($body['data']['charge']);
        self::assertSame(0, $this->rowsWhere('rm_charges', "type = 'utility' AND status = 'open'"));

        [$status, $body] = $this->call($manager, 'DELETE', '/expenses/' . $expense, null, [], 'expense-delete-1');
        self::assertSame(204, $status, (string) wp_json_encode($body));
        [$status] = $this->call($manager, 'GET', '/expenses/' . $expense);
        self::assertSame(404, $status);
        self::assertSame(1, $this->rowsWhere('rm_expenses', 'deleted_at IS NOT NULL'));
        self::assertSame(
            ['expense.created', 'expense.updated', 'expense.deleted'],
            array_values(array_unique(array_map('strval', $this->db->get_col($this->db->prepare(
                "SELECT action FROM %i WHERE account_id = %d AND action LIKE 'expense.%%' ORDER BY id",
                $this->db->prefix . 'rm_audit_log',
                $this->world->a->id
            )))))
        );
    }

    public function testAPaidChargeBlocksDeletionButTheExpenseCanBeArchived(): void
    {
        $owner = $this->world->a->user('owner');
        [$unit] = $this->contract('شقة 2');
        [$status, $body] = $this->call($owner, 'POST', '/expenses', [
            'unit_id' => $unit, 'spent_on' => $this->daysAgo(5), 'category' => 'maintenance',
            'amount' => $this->egp(20000), 'responsibility' => 'renter',
        ], [], 'expense-create-2');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        self::assertSame('maintenance', $body['data']['charge']['type']);
        $expense = $body['data']['id'];
        $charge = $body['data']['charge']['id'];
        [$status, $body] = $this->call($owner, 'POST', '/payments', [
            'renter_id' => $this->renter, 'amount' => $this->egp(5000), 'received_on' => $this->today,
            'method' => 'cash', 'allocations' => [['charge_id' => $charge, 'amount' => $this->egp(5000)]],
        ], [], 'expense-pay-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));

        [$status, $body] = $this->call($owner, 'DELETE', '/expenses/' . $expense, null, [], 'expense-delete-2');
        self::assertSame([409, 'expense_charge_paid'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($owner, 'PUT', '/expenses/' . $expense, [
            'unit_id' => $unit, 'spent_on' => $this->daysAgo(5), 'category' => 'maintenance',
            'amount' => $this->egp(30000), 'responsibility' => 'renter',
        ], [], 'expense-edit-4');
        self::assertSame([409, 'expense_charge_paid'], [$status, $body['error']['code']]);

        [$status, $body] = $this->call($owner, 'POST', '/expenses/' . $expense . '/archive', [], [], 'expense-arch-1');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertNotNull($body['data']['archived_at']);
        [, $body] = $this->call($owner, 'GET', '/expenses');
        self::assertSame([], $body['data']);
        [, $body] = $this->call($owner, 'GET', '/expenses', null, ['archived' => '1']);
        self::assertSame([$expense], array_column($body['data'], 'id'));
        [$status, $body] = $this->call($owner, 'POST', '/expenses/' . $expense . '/restore', [], [], 'expense-rest-1');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertNull($body['data']['archived_at']);
    }

    public function testTheBoardFiltersAndSumsAndRejectsBadInput(): void
    {
        $manager = $this->world->a->user('manager');
        [$unit] = $this->contract('شقة 3');
        [, $body] = $this->call($manager, 'POST', '/units', ['name' => 'شقة فاضية', 'type' => 'apartment']);
        $empty = $body['data']['id'];
        foreach (
            [
                [$unit, 'cleaning', 10000, 'owner'],
                [$unit, 'water', 2000, 'shared'],
                [$empty, 'taxes', 50000, 'owner'],
            ] as $i => [$where, $category, $amount, $who]
        ) {
            [$status, $body] = $this->call($manager, 'POST', '/expenses', [
                'unit_id' => $where, 'spent_on' => $this->daysAgo(3 + $i), 'category' => $category,
                'amount' => $this->egp($amount), 'responsibility' => $who,
            ], [], 'expense-board-' . $i);
            self::assertSame(201, $status, (string) wp_json_encode($body));
            self::assertNull($body['data']['charge'], 'Only the renter\'s share is billed.');
        }
        [, $body] = $this->call($manager, 'GET', '/expenses');
        self::assertSame([3, 62000], [$body['meta']['total'], $body['meta']['sum']['amount']]);
        self::assertSame(['cleaning', 'water', 'taxes'], array_column($body['data'], 'category'));
        [, $body] = $this->call($manager, 'GET', '/expenses', null, ['unit_id' => $unit]);
        self::assertSame([2, 12000], [$body['meta']['total'], $body['meta']['sum']['amount']]);
        [, $body] = $this->call($manager, 'GET', '/expenses', null, ['category' => 'taxes']);
        self::assertSame([50000], array_map(static fn (array $row): int => $row['amount']['amount'], $body['data']));
        [$status, $body] = $this->call($manager, 'GET', '/expenses', null, ['unit_id' => '01NOTAUNIT0000000000000000']);
        self::assertSame([400, 'not_found'], [$status, $body['error']['details']['fields']['unit_id'] ?? null]);

        [$status, $body] = $this->call($manager, 'POST', '/expenses', [
            'unit_id' => $empty, 'spent_on' => $this->daysAgo(1), 'category' => 'internet',
            'amount' => $this->egp(5000), 'responsibility' => 'renter',
        ], [], 'expense-bad-1');
        self::assertSame(
            [400, 'no_active_contract'],
            [$status, $body['error']['details']['fields']['responsibility'] ?? null]
        );
        [$status, $body] = $this->call($manager, 'POST', '/expenses', [
            'unit_id' => $unit, 'spent_on' => $this->daysAgo(-3), 'category' => 'party',
            'amount' => $this->egp(0), 'responsibility' => 'someone',
        ], [], 'expense-bad-2');
        self::assertSame(400, $status, (string) wp_json_encode($body));
        $fields = $body['error']['details']['fields'];
        ksort($fields);
        self::assertSame(['amount', 'category', 'responsibility'], array_keys($fields));
        self::assertSame('too_small', $fields['amount']);
        [$status, $body] = $this->call($manager, 'POST', '/expenses', [
            'unit_id' => $unit, 'spent_on' => $this->daysAgo(-3), 'category' => 'other',
            'amount' => $this->egp(100), 'responsibility' => 'owner',
        ], [], 'expense-bad-3');
        self::assertSame([400, 'too_large'], [$status, $body['error']['details']['fields']['spent_on'] ?? null]);
        self::assertSame(3, $this->rowsWhere('rm_expenses', '1 = 1'));
    }

    public function testRentersCannotSeeOrRecordExpenses(): void
    {
        $renter = $this->world->a->user('renter');
        [$unit] = $this->contract('شقة 4');
        [$status, $body] = $this->call($renter, 'GET', '/expenses');
        self::assertSame([403, 'permission_denied'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($renter, 'POST', '/expenses', [
            'unit_id' => $unit, 'spent_on' => $this->daysAgo(1), 'category' => 'other',
            'amount' => $this->egp(100), 'responsibility' => 'owner',
        ], [], 'expense-renter-1');
        self::assertSame([403, 'permission_denied'], [$status, $body['error']['code']]);
        self::assertSame(0, $this->rowsWhere('rm_expenses', '1 = 1'));
    }

    /** @return array{0: string, 1: string} the unit's and the active contract's public ids */
    private function contract(string $unitName): array
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'POST', '/units', ['name' => $unitName, 'type' => 'apartment']);
        $unit = $body['data']['id'];
        [$status, $body] = $this->call($owner, 'POST', '/contracts', [
            'unit_id' => $unit, 'renter_id' => $this->renter, 'start_date' => $this->daysAgo(60),
            'end_date' => $this->daysAgo(-300), 'rent' => $this->egp(500000), 'frequency' => 1,
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $id = $body['data']['id'];
        [$status, $body] = $this->call($owner, 'POST', '/contracts/' . $id . '/activate', [], [], 'activate-' . $id);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        return [$unit, $id];
    }

    private function invoice(int $user): string
    {
        wp_set_current_user($user);
        $request = new WP_REST_Request('POST', '/' . Route::NAMESPACE . '/documents');
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        $request->set_body_params(['type' => 'expense_invoice']);
        $path = (string) wp_tempnam('rm-test-upload');
        file_put_contents($path, SampleFiles::png());
        $this->temporary[] = $path;
        $request->set_file_params(['file' => [
            'name' => 'invoice.png', 'type' => 'image/png', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK,
            'size' => strlen(SampleFiles::png()),
        ]]);
        $response = rest_do_request($request);
        self::assertSame(201, $response->get_status(), (string) wp_json_encode($response->get_data()));
        $data = json_decode((string) wp_json_encode($response->get_data()), true);
        self::assertIsArray($data);
        return (string) $data['data']['id'];
    }

    private function daysAgo(int $days): string
    {
        return (new DateTimeImmutable($this->today))->modify(-$days . ' days')->format('Y-m-d');
    }

    /** @return array{amount: int, currency: string} */
    private function egp(int $amount): array
    {
        return ['amount' => $amount, 'currency' => 'EGP'];
    }

    private function chargeRow(string $where): string
    {
        return (string) $this->db->get_var($this->db->prepare(
            'SELECT public_id FROM %i WHERE account_id = %d AND ' . $where . ' ORDER BY id DESC LIMIT 1',
            $this->db->prefix . 'rm_charges',
            $this->world->a->id
        ));
    }

    private function chargeStatus(string $publicId): string
    {
        return (string) $this->db->get_var($this->db->prepare(
            'SELECT status FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_charges',
            $publicId
        ));
    }

    private function rowsWhere(string $table, string $where): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d AND ' . $where,
            $this->db->prefix . $table,
            $this->world->a->id
        ));
    }

    private function renterRow(string $name): string
    {
        $publicId = strtoupper(substr(bin2hex(random_bytes(13)), 0, 26));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_renters', [
            'account_id' => $this->world->a->id, 'public_id' => $publicId, 'party_type' => 'individual',
            'full_name' => $name, 'mobile' => '+2010' . random_int(10000000, 99999999),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        return $publicId;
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
