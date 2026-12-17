<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Http\StreamedRestResponse;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

/**
 * The MVP reports (PLAN T10.2): overdue by age, monthly income, the receipt register and held deposits, each as
 * JSON, CSV and PDF, for owners and managers of the account only.
 */
final class ReportsTest extends DatabaseTestCase
{
    private const REPORTS = ['overdue', 'income', 'receipts', 'deposits'];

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

    public function testOverdueChargesFallIntoAgeBuckets(): void
    {
        $a = $this->world->a->id;
        $sara = $this->renterRow($a, 'سارة');
        $omar = $this->renterRow($a, 'عمر');
        $unit = $this->unitRow($a, 'شقة 1');
        $this->charge($a, $sara, $unit, -10, 100000);
        $this->charge($a, $sara, $unit, -45, 200000, paid: 50000);
        $this->charge($a, $omar, null, -75, 300000);
        $this->charge($a, $omar, null, -200, 400000);
        $this->charge($a, $sara, $unit, -10, 700000, grace: 15);
        $this->charge($a, $sara, $unit, -5, 800000, status: 'settled');
        $this->charge($a, $sara, $unit, 0, 900000);
        $this->charge($this->world->b->id, $this->renterRow($this->world->b->id, 'غريب'), null, -20, 999900);
        $manager = $this->world->a->user('manager');

        [$status, $body] = $this->call($manager, '/reports/overdue');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        $data = $body['data'];
        self::assertSame($this->today->format('Y-m-d'), $data['as_of']);
        self::assertSame(['91_plus', '61_90', '31_60', '1_30'], array_column($data['rows'], 'bucket'));
        self::assertSame([200, 75, 45, 10], array_column($data['rows'], 'days_overdue'));
        self::assertSame(150000, $data['rows'][2]['remaining']['amount']);
        self::assertSame('شقة 1', $data['rows'][3]['unit']['name']);
        self::assertNull($data['rows'][0]['unit']);
        self::assertSame(
            ['1_30' => 100000, '31_60' => 150000, '61_90' => 300000, '91_plus' => 400000],
            array_map(static fn (array $money): int => $money['amount'], $data['buckets'])
        );
        self::assertSame(['amount' => 950000, 'currency' => 'EGP'], $data['total']);

        [, $body] = $this->call($manager, '/reports/overdue', ['renter_id' => $omar]);
        self::assertSame(700000, $body['data']['total']['amount']);
        [, $body] = $this->call($manager, '/reports/overdue', ['unit_id' => $this->unitPublicId($unit)]);
        self::assertSame(250000, $body['data']['total']['amount']);

        $foreign = $this->renterRow($this->world->b->id, 'آخر');
        self::assertSame(404, $this->call($manager, '/reports/overdue', ['renter_id' => $foreign])[0]);
        self::assertSame(404, $this->call($manager, '/reports/overdue', ['unit_id' => 'not-an-id'])[0]);
        [$status, $body] = $this->call($manager, '/reports/overdue', ['sort' => 'amount']);
        self::assertSame([400, 'unknown'], [$status, $body['error']['details']['fields']['sort'] ?? null]);

        [$file, $csv] = $this->file($manager, '/reports/overdue/csv');
        self::assertSame('text/csv; charset=utf-8', $file->mime);
        self::assertStringStartsWith("\u{FEFF}", $csv);
        self::assertStringContainsString('سارة', $csv);
        self::assertStringContainsString('9500.00', $csv);
        self::assertStringNotContainsString('غريب', $csv);
        [$file, $pdf] = $this->file($manager, '/reports/overdue/pdf');
        self::assertSame('application/pdf', $file->mime);
        self::assertStringStartsWith('%PDF-', $pdf);
    }

    public function testIncomeComparesWhatCameInWithWhatWasDue(): void
    {
        $owner = $this->world->a->user('owner');
        $renter = $this->renterRow($this->world->a->id, 'سارة');
        $start = $this->today->modify('first day of -2 months');
        $contract = $this->contract($renter, 'شقة 1', $start, $this->today->modify('+60 days'));
        [$status, $body] = $this->post($owner, '/payments', [
            'renter_id' => $renter, 'amount' => ['amount' => 1500000, 'currency' => 'EGP'],
            'received_on' => $this->today->format('Y-m-d'), 'method' => 'cash',
        ], 'income-pay-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));

        $from = $start->format('Y-m');
        $to = $this->today->format('Y-m');
        [$status, $body] = $this->call($owner, '/reports/income', ['from' => $from, 'to' => $to]);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        $data = $body['data'];
        self::assertSame(['from' => $from, 'to' => $to], $data['filters']);
        self::assertCount(3, $data['rows']);
        $expected = [];
        foreach ($this->rentDueDates($contract) as $due) {
            $expected[substr($due, 0, 7)] = ($expected[substr($due, 0, 7)] ?? 0) + 500000;
        }
        foreach ($data['rows'] as $row) {
            $collected = $row['month'] === $to ? 500000 : 0;
            self::assertSame($expected[$row['month']] ?? 0, $row['expected']['amount'], $row['month']);
            self::assertSame($collected, $row['collected']['amount'], 'The deposit is not income.');
            self::assertSame($collected - $row['expected']['amount'], $row['difference']['amount']);
        }
        self::assertSame(500000, $data['total']['collected']['amount']);

        $errors = [
            [['from' => '2020-01', 'to' => $to], 'to', 'too_large'],
            [['from' => $to, 'to' => $from], 'to', 'too_small'],
            [['from' => '2026-13'], 'from', 'invalid'],
        ];
        foreach ($errors as [$query, $field, $code]) {
            [$status, $body] = $this->call($owner, '/reports/income', $query);
            self::assertSame([400, $code], [$status, $body['error']['details']['fields'][$field] ?? null]);
        }
        [, $csv] = $this->file($owner, '/reports/income/csv', ['from' => $from, 'to' => $to]);
        self::assertStringContainsString($to . ',', $csv);
    }

    public function testTheReceiptRegisterCountsIssuedAndVoidedReceipts(): void
    {
        $owner = $this->world->a->user('owner');
        $sara = $this->renterRow($this->world->a->id, 'سارة');
        $omar = $this->renterRow($this->world->a->id, 'عمر');
        foreach ([[$sara, 300000], [$sara, 200000], [$omar, 100000]] as $i => [$renter, $amount]) {
            [$status, $body] = $this->post($owner, '/payments', [
                'renter_id' => $renter, 'amount' => ['amount' => $amount, 'currency' => 'EGP'],
                'received_on' => $this->today->format('Y-m-d'), 'method' => 'cash',
            ], 'register-pay-' . $i);
            self::assertSame(201, $status, (string) wp_json_encode($body));
        }
        $this->db->query($this->db->prepare(
            'UPDATE %i SET status = %s, voided_at = %s, void_reason = %s WHERE account_id = %d AND amount = %d',
            $this->db->prefix . 'rm_receipts',
            'voided',
            gmdate('Y-m-d H:i:s'),
            'خطأ في المبلغ',
            $this->world->a->id,
            200000
        ));

        [$status, $body] = $this->call($owner, '/reports/receipts');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        $data = $body['data'];
        self::assertCount(3, $data['rows']);
        self::assertSame(['count' => 2, 'amount' => ['amount' => 400000, 'currency' => 'EGP']], $data['issued']);
        self::assertSame(['count' => 1, 'amount' => ['amount' => 200000, 'currency' => 'EGP']], $data['voided']);
        [, $body] = $this->call($owner, '/reports/receipts', ['status' => 'voided']);
        self::assertSame(['خطأ في المبلغ'], array_column($body['data']['rows'], 'void_reason'));
        [, $body] = $this->call($owner, '/reports/receipts', ['renter_id' => $omar]);
        self::assertSame(['عمر'], array_column(array_column($body['data']['rows'], 'renter'), 'name'));

        $year = $this->today->modify('-400 days')->format('Y-m-d');
        [$status, $body] = $this->call($owner, '/reports/receipts', ['from' => $year]);
        self::assertSame([400, 'too_large'], [$status, $body['error']['details']['fields']['to'] ?? null]);
        $later = $this->today->modify('+1 day')->format('Y-m-d');
        [$status, $body] = $this->call($owner, '/reports/receipts', ['from' => $later]);
        self::assertSame([400, 'too_small'], [$status, $body['error']['details']['fields']['to'] ?? null]);
        [$file, $pdf] = $this->file($owner, '/reports/receipts/pdf');
        self::assertSame('application/pdf', $file->mime);
        self::assertStringStartsWith('%PDF-', $pdf);
    }

    public function testDepositsShowWhatEachContractHoldsAfterRenewals(): void
    {
        $owner = $this->world->a->user('owner');
        $sara = $this->renterRow($this->world->a->id, 'سارة');
        $start = $this->today->modify('first day of -1 month');
        $first = $this->contract($sara, 'شقة 1', $start, $this->today->modify('+60 days'));
        $omar = $this->renterRow($this->world->a->id, 'عمر');
        $this->contract($omar, 'شقة 2', $start, $this->today->modify('+60 days'));
        [$status] = $this->post($owner, '/payments', [
            'renter_id' => $sara, 'amount' => ['amount' => 1500000, 'currency' => 'EGP'],
            'received_on' => $this->today->format('Y-m-d'), 'method' => 'cash',
        ], 'deposit-pay-1');
        self::assertSame(201, $status);

        [$status, $body] = $this->call($owner, '/reports/deposits');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame([$first], array_column(array_column($body['data']['rows'], 'contract'), 'id'));
        self::assertSame(1000000, $body['data']['rows'][0]['held']['amount']);
        self::assertSame('سارة', $body['data']['rows'][0]['renter']['name']);
        self::assertSame(1000000, $body['data']['total']['amount']);

        $renewal = $this->contract($sara, 'شقة 3', $this->today->modify('+61 days'), $this->today->modify('+400 days'));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_deposit_transfers', [
            'account_id' => $this->world->a->id, 'from_contract_id' => $this->contractId($first),
            'to_contract_id' => $this->contractId($renewal), 'created_at' => $now, 'updated_at' => $now,
        ]);
        [, $body] = $this->call($owner, '/reports/deposits');
        self::assertSame([$renewal], array_column(array_column($body['data']['rows'], 'contract'), 'id'));
        self::assertSame(1000000, $body['data']['total']['amount']);

        [$status, $body] = $this->call($owner, '/reports/deposits', ['renter_id' => $sara]);
        self::assertSame([400, 'unknown'], [$status, $body['error']['details']['fields']['renter_id'] ?? null]);
        [, $csv] = $this->file($owner, '/reports/deposits/csv');
        self::assertStringContainsString('10000.00', $csv);
    }

    public function testRentersAndOutsidersAreRefused(): void
    {
        $renter = $this->world->a->user('renter');
        foreach (self::REPORTS as $report) {
            foreach (['', '/csv', '/pdf'] as $tail) {
                self::assertSame(403, $this->call($renter, '/reports/' . $report . $tail)[0], $report . $tail);
                self::assertSame(401, $this->call(null, '/reports/' . $report . $tail)[0], $report . $tail);
            }
        }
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
        [, $body] = $this->post($owner, '/units', ['name' => $unit, 'type' => 'apartment']);
        [$status, $body] = $this->post($owner, '/contracts', [
            'unit_id' => $body['data']['id'], 'renter_id' => $renter, 'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'), 'rent' => ['amount' => 500000, 'currency' => 'EGP'],
            'frequency' => 1, 'grace_days' => 0, 'deposit' => ['amount' => 1000000, 'currency' => 'EGP'],
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $id = $body['data']['id'];
        [$status, $body] = $this->post($owner, '/contracts/' . $id . '/activate', [], 'activate-' . $id);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        return $id;
    }

    private function contractId(string $publicId): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT id FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_contracts',
            $publicId
        ));
    }

    private function charge(
        int $account,
        string $renter,
        ?int $unit,
        int $dueInDays,
        int $amount,
        int $paid = 0,
        int $grace = 0,
        string $status = 'open'
    ): void {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_charges', [
            'account_id' => $account, 'public_id' => $this->ulid(), 'renter_id' => $this->renterId($renter),
            'unit_id' => $unit, 'type' => 'other', 'status' => $status,
            'due_date' => $this->today->modify($dueInDays . ' days')->format('Y-m-d'), 'grace_days' => $grace,
            'amount' => $amount, 'paid_amount_cache' => $paid, 'currency' => 'EGP', 'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function unitRow(int $account, string $name): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_units', [
            'account_id' => $account, 'public_id' => $this->ulid(), 'name' => $name, 'type' => 'apartment',
            'availability_flag' => 'available', 'created_at' => $now, 'updated_at' => $now,
        ]);
        return (int) $this->db->insert_id;
    }

    private function unitPublicId(int $id): string
    {
        return (string) $this->db->get_var($this->db->prepare(
            'SELECT public_id FROM %i WHERE id = %d',
            $this->db->prefix . 'rm_units',
            $id
        ));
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
     * @param array<string, string> $query
     * @return array{0: \RentalManager\Kernel\Http\FileResponse, 1: string}
     */
    private function file(int $user, string $path, array $query = []): array
    {
        wp_set_current_user($user);
        $request = new WP_REST_Request('GET', '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        $request->set_query_params($query);
        $response = rest_do_request($request);
        self::assertInstanceOf(StreamedRestResponse::class, $response, (string) wp_json_encode($response->get_data()));
        $bytes = (string) stream_get_contents($response->file->stream);
        fclose($response->file->stream);
        return [$response->file, $bytes];
    }

    /**
     * @param array<string, string> $query
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(?int $user, string $path, array $query = []): array
    {
        wp_set_current_user($user ?? 0);
        $request = new WP_REST_Request('GET', '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        $request->set_query_params($query);
        return $this->send($request);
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
        if ($key !== null) {
            $request->set_header('Idempotency-Key', $key);
        }
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode((object) $body));
        return $this->send($request);
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    private function send(WP_REST_Request $request): array
    {
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }
}
