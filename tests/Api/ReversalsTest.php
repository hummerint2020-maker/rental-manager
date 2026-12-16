<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Http\StreamedRestResponse;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;

/** The owner reverses a payment and its receipt is voided (PLAN T5.5), then records it again (DOMAIN §11). */
final class ReversalsTest extends DatabaseTestCase
{
    private const PASSWORD = 'correct horse battery';

    private World $world;
    private string $renter;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
        $this->world = new World($this->db);
        $this->renter = $this->renterRow('منى');
        $this->db->update(
            $this->db->prefix . 'rm_memberships',
            ['renter_id' => $this->renterId($this->renter)],
            ['id' => $this->world->a->memberships['renter']]
        );
        wp_set_password(self::PASSWORD, $this->world->a->user('owner'));
        wp_set_password(self::PASSWORD, $this->world->a->user('manager'));
    }

    protected function tearDown(): void
    {
        $container = (new ReflectionProperty(Kernel::class, 'container'))->getValue(Kernel::boot());
        self::assertInstanceOf(Container::class, $container);
        $storage = $container->get(StorageInterface::class);
        self::assertInstanceOf(StorageInterface::class, $storage);
        $documents = $this->db->prefix . 'rm_documents';
        foreach ((array) $this->db->get_col($this->db->prepare('SELECT storage_key FROM %i', $documents)) as $key) {
            $storage->delete((string) $key);
        }
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testReversingReopensTheChargesAndVoidsTheReceiptOnce(): void
    {
        $owner = $this->world->a->user('owner');
        $this->contract($this->renter, 'شقة 4');
        [$status, $body] = $this->call($owner, 'POST', '/payments', $this->payment(1200000), [], 'reverse-pay-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $payment = $body['data'];
        self::assertSame([1000000, 200000], $this->paid());
        $this->downloadPdf($payment['receipt']['id']);
        self::assertSame(1, $this->rowsWhere('rm_documents', "type = 'receipt_pdf'"));

        $reverse = ['reason' => 'المبلغ مسجل بالخطأ', 'password' => self::PASSWORD];
        $path = '/payments/' . $payment['id'] . '/reverse';
        [$status, $body] = $this->call($owner, 'POST', $path, $reverse, [], 'reverse-1');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame('reversed', $body['data']['status']);
        self::assertSame(['voided'], [$body['data']['receipt']['status']]);
        self::assertSame([true, true], array_column($body['data']['allocations'], 'reversed'));
        self::assertSame(0, $body['data']['allocated']['amount']);
        self::assertSame([0, 0], $this->paid(), 'The charges are open again.');
        self::assertSame(['open', 'open'], $this->statuses());
        self::assertSame(0, $this->rowsWhere('rm_documents', "type = 'receipt_pdf'"), 'The kept PDF is dropped.');
        $this->downloadPdf($payment['receipt']['id']);
        self::assertSame(1, $this->rowsWhere('rm_documents', "type = 'receipt_pdf'"), 'It is made again, voided.');

        $reversal = $this->db->get_row($this->db->prepare(
            'SELECT kind, direction, amount, status, reverses_transaction_id FROM %i'
                . ' WHERE account_id = %d AND kind = %s',
            $this->db->prefix . 'rm_transactions',
            $this->world->a->id,
            'reversal'
        ), ARRAY_A);
        self::assertIsArray($reversal);
        self::assertSame(
            ['out', '1200000', 'posted'],
            [$reversal['direction'], $reversal['amount'], $reversal['status']]
        );
        self::assertSame($this->transactionId($payment['id']), (int) $reversal['reverses_transaction_id']);

        [$status, $body] = $this->call($owner, 'GET', '/receipts/' . $payment['receipt']['id']);
        self::assertSame(200, $status, 'A voided receipt stays readable.');
        self::assertSame('voided', $body['data']['status']);
        self::assertSame('المبلغ مسجل بالخطأ', $body['data']['void_reason']);
        self::assertNotNull($body['data']['voided_at']);
        self::assertSame($payment['receipt']['number'], $body['data']['snapshot']['number']);
        [$status] = $this->call($this->world->a->user('renter'), 'GET', '/receipts/' . $payment['receipt']['id']);
        self::assertSame(200, $status);
        [, $body] = $this->call($owner, 'GET', '/renters/' . $this->renter . '/credit');
        self::assertSame(0, $body['data']['credit']['amount']);

        [$status, $body] = $this->call($owner, 'POST', $path, $reverse, [], 'reverse-2');
        self::assertSame(409, $status);
        self::assertSame('transaction_already_reversed', $body['error']['code']);
        self::assertSame(1, $this->rowsWhere('rm_transactions', "kind = 'reversal'"));
        self::assertSame(1, $this->rowsWhere('rm_audit_log', "action = 'payment.reversed'"));
    }

    public function testOnlyTheOwnerWithTheirPasswordAndAReasonCanReverse(): void
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'POST', '/payments', $this->payment(5000), [], 'reverse-pay-2');
        $path = '/payments/' . $body['data']['id'] . '/reverse';

        $wrong = ['reason' => 'خطأ', 'password' => 'wrong'];
        [$status, $body] = $this->call($owner, 'POST', $path, $wrong, [], 'reverse-3');
        self::assertSame(422, $status);
        self::assertSame('password_incorrect', $body['error']['code']);
        [$status, $body] = $this->call($owner, 'POST', $path, ['reason' => '  ', 'password' => ''], [], 'reverse-4');
        self::assertSame(400, $status);
        self::assertSame(['password' => 'required', 'reason' => 'required'], $body['error']['details']['fields']);
        $long = ['reason' => str_repeat('س', 501), 'password' => self::PASSWORD];
        [$status, $body] = $this->call($owner, 'POST', $path, $long, [], 'reverse-5');
        self::assertSame(['reason' => 'too_long'], $body['error']['details']['fields']);
        $good = ['reason' => 'خطأ', 'password' => self::PASSWORD];
        [$status] = $this->call($this->world->a->user('manager'), 'POST', $path, $good, [], 'reverse-6');
        self::assertSame(403, $status);
        [$status] = $this->call($this->world->a->user('renter'), 'POST', $path, $good, [], 'reverse-7');
        self::assertSame(403, $status);
        [$status] = $this->call($owner, 'POST', $path, $good);
        self::assertSame(400, $status, 'An Idempotency-Key is required.');
        self::assertSame(0, $this->rowsWhere('rm_transactions', "kind = 'reversal'"));

        [$status] = $this->call($owner, 'POST', $path, $good, [], 'reverse-8');
        self::assertSame(200, $status);
        $fingerprints = (array) $this->db->get_col($this->db->prepare(
            'SELECT fingerprint FROM %i',
            $this->db->prefix . 'rm_idempotency_keys'
        ));
        $withPassword = hash('sha256', (string) wp_json_encode($good));
        self::assertNotContains($withPassword, $fingerprints);
    }

    public function testAReversedPaymentCanBeRecordedAgainUnderANewNumber(): void
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'POST', '/payments', $this->payment(5000), [], 'reverse-pay-3');
        $old = $body['data']['receipt'];
        $reverse = ['reason' => 'رقم مرجع خطأ', 'password' => self::PASSWORD];
        $path = '/payments/' . $body['data']['id'] . '/reverse';
        [$status] = $this->call($owner, 'POST', $path, $reverse, [], 'reverse-9');
        self::assertSame(200, $status);
        [, $body] = $this->call($owner, 'POST', '/payments', $this->payment(4000), [], 'reverse-pay-4');
        $issued = $body['data']['receipt'];

        $again = $this->payment(5000) + ['reference' => 'IP-2', 'replaces_receipt_id' => $issued['id']];
        [$status, $body] = $this->call($owner, 'POST', '/payments', $again, [], 'reverse-pay-5');
        self::assertSame(['replaces_receipt_id' => 'not_voided'], $body['error']['details']['fields']);
        $again['replaces_receipt_id'] = $old['id'];
        [$status, $body] = $this->call($owner, 'POST', '/payments', $again, [], 'reverse-pay-6');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $new = $body['data']['receipt'];
        self::assertNotSame($old['number'], $new['number']);
        [, $body] = $this->call($owner, 'GET', '/receipts/' . $new['id']);
        self::assertSame($old['number'], $body['data']['snapshot']['replaces']);
        [, $body] = $this->call($owner, 'GET', '/receipts/' . $old['id']);
        self::assertSame(['id' => $new['id'], 'number' => $new['number']], $body['data']['replaced_by']);
        [$status, $body] = $this->call($owner, 'POST', '/payments', $again, [], 'reverse-pay-7');
        self::assertSame(['replaces_receipt_id' => 'already_replaced'], $body['error']['details']['fields']);
        $other = $this->renterRow('سامي');
        $elsewhere = ['renter_id' => $other] + $again;
        [$status, $body] = $this->call($owner, 'POST', '/payments', $elsewhere, [], 'reverse-pay-8');
        self::assertSame('other_renter', $body['error']['details']['fields']['replaces_receipt_id']);
    }

    private function downloadPdf(string $receipt): void
    {
        wp_set_current_user($this->world->a->user('owner'));
        $request = new WP_REST_Request('GET', '/' . Route::NAMESPACE . '/receipts/' . $receipt . '/pdf');
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        $response = rest_do_request($request);
        self::assertInstanceOf(StreamedRestResponse::class, $response);
        fclose($response->file->stream);
    }

    /** @return list<int> the paid amount of the renter's charges, oldest due first */
    private function paid(): array
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'GET', '/charges', null, ['renter_id' => $this->renter]);
        return array_slice(array_map(static fn (array $c): int => $c['paid']['amount'], $body['data']), 0, 2);
    }

    /** @return list<string> */
    private function statuses(): array
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'GET', '/charges', null, ['renter_id' => $this->renter]);
        return array_slice(array_column($body['data'], 'status'), 0, 2);
    }

    private function transactionId(string $publicId): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT id FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_transactions',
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

    /** @return array<string, mixed> */
    private function payment(int $amount): array
    {
        return [
            'renter_id' => $this->renter, 'amount' => ['amount' => $amount, 'currency' => 'EGP'],
            'received_on' => '2026-12-01', 'method' => 'instapay',
        ];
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

    private function renterId(string $publicId): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT id FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_renters',
            $publicId
        ));
    }

    /** An active one-year contract on a new unit: a 10,000 EGP deposit and 5,000 EGP a month from 2027. */
    private function contract(string $renter, string $unitName): string
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'POST', '/units', ['name' => $unitName, 'type' => 'apartment']);
        [$status, $body] = $this->call($owner, 'POST', '/contracts', [
            'unit_id' => $body['data']['id'], 'renter_id' => $renter, 'start_date' => '2027-01-01',
            'end_date' => '2027-12-31', 'rent' => ['amount' => 500000, 'currency' => 'EGP'], 'frequency' => 1,
            'deposit' => ['amount' => 1000000, 'currency' => 'EGP'],
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $id = $body['data']['id'];
        [$status] = $this->call($owner, 'POST', '/contracts/' . $id . '/activate', [], [], 'activate-' . $id);
        self::assertSame(200, $status);
        return $id;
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
