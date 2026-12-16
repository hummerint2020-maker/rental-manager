<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

/** Staff put a renter's credit towards a charge or pay it back, and credit never turns negative (PLAN T5.6). */
final class CreditTest extends DatabaseTestCase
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
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testCreditGoesToAChargeOrBackToTheRenterButNeverBelowZero(): void
    {
        $owner = $this->world->a->user('owner');
        $manager = $this->world->a->user('manager');
        $this->contract($this->renter, 'شقة 4');
        $pay = $this->payment(200000) + ['allocations' => []];
        [$status, $body] = $this->call($owner, 'POST', '/payments', $pay, [], 'credit-pay-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $payment = $body['data']['id'];
        self::assertSame(200000, $this->credit());
        $rent = $this->chargeOf('rent');
        $base = '/renters/' . $this->renter . '/credit';

        $use = ['charge_id' => $rent, 'amount' => $this->egp(150000)];
        [$status, $body] = $this->call($manager, 'POST', $base . '/allocations', $use, [], 'credit-use-1');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame(50000, $body['data']['credit']['amount']);
        self::assertSame($rent, $body['data']['charge']['id']);
        self::assertSame(150000, $body['data']['charge']['paid']['amount']);
        [, $body] = $this->call($owner, 'GET', '/payments/' . $payment);
        $amounts = array_map(static fn (array $line): int => $line['amount']['amount'], $body['data']['allocations']);
        self::assertSame([150000], $amounts);
        self::assertSame(1, $this->rowsWhere('rm_receipts', '1 = 1'), 'Using credit issues no new receipt.');

        [$status, $body] = $this->call($owner, 'POST', $base . '/allocations', [
            'charge_id' => $rent, 'amount' => $this->egp(60000),
        ], [], 'credit-use-2');
        self::assertSame(422, $status);
        self::assertSame('insufficient_credit', $body['error']['code']);

        $refund = ['amount' => $this->egp(50000), 'paid_on' => '2026-12-02', 'method' => 'cash', 'reference' => 'R-1'];
        [$status, $body] = $this->call($manager, 'POST', $base . '/refunds', $refund, [], 'credit-refund-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        self::assertSame(0, $body['data']['credit']['amount']);
        self::assertSame(['posted', 50000, '2026-12-02', 'cash', 'R-1'], [
            $body['data']['refund']['status'], $body['data']['refund']['amount']['amount'],
            $body['data']['refund']['paid_on'], $body['data']['refund']['method'], $body['data']['refund']['reference'],
        ]);
        $row = $this->db->get_row($this->db->prepare(
            'SELECT direction, kind, amount FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_transactions',
            $body['data']['refund']['id']
        ), ARRAY_A);
        self::assertSame(['direction' => 'out', 'kind' => 'refund', 'amount' => '50000'], $row);
        [$status] = $this->call($manager, 'POST', $base . '/refunds', $refund, [], 'credit-refund-1');
        self::assertSame(201, $status, 'A repeated request is answered once.');
        self::assertSame(1, $this->rowsWhere('rm_transactions', "kind = 'refund'"));

        [$status, $body] = $this->call($manager, 'POST', $base . '/refunds', [
            'amount' => $this->egp(1), 'paid_on' => '2026-12-02', 'method' => 'cash',
        ], [], 'credit-refund-2');
        self::assertSame([422, 'insufficient_credit'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($manager, 'POST', $base . '/allocations', [
            'charge_id' => $this->chargeOf('deposit'), 'amount' => $this->egp(1),
        ], [], 'credit-use-3');
        self::assertSame([422, 'insufficient_credit'], [$status, $body['error']['code']]);
        self::assertSame(0, $this->credit());

        [$status, $body] = $this->call($owner, 'POST', '/payments/' . $payment . '/reverse', [
            'reason' => 'خطأ', 'password' => self::PASSWORD,
        ], [], 'credit-reverse-1');
        self::assertSame([422, 'reversal_credit_refunded'], [$status, $body['error']['code']]);
        self::assertSame(1, $this->rowsWhere('rm_audit_log', "action = 'credit.allocated'"));
        self::assertSame(1, $this->rowsWhere('rm_audit_log', "action = 'credit.refunded'"));
    }

    public function testCreditActionsCheckTheirInputAndWhoAsks(): void
    {
        $owner = $this->world->a->user('owner');
        $this->contract($this->renter, 'شقة 5');
        $this->call($owner, 'POST', '/payments', $this->payment(100000) + ['allocations' => []], [], 'credit-pay-2');
        $base = '/renters/' . $this->renter . '/credit';
        $other = $this->renterRow('سعيد');
        $this->contract($other, 'شقة 6');
        [, $body] = $this->call($owner, 'GET', '/charges', null, ['renter_id' => $other]);
        $foreign = $body['data'][0]['id'];

        [$status, $body] = $this->call($owner, 'POST', $base . '/allocations', [
            'charge_id' => $foreign, 'amount' => $this->egp(1000),
        ], [], 'credit-input-1');
        self::assertSame(400, $status);
        self::assertSame(['charge_id' => 'not_found'], $body['error']['details']['fields']);
        [$status, $body] = $this->call($owner, 'POST', $base . '/allocations', [
            'charge_id' => $this->chargeOf('rent'), 'amount' => ['amount' => 1000, 'currency' => 'USD'],
        ], [], 'credit-input-2');
        self::assertSame(400, $status);
        self::assertSame(['amount' => 'currency_mismatch'], $body['error']['details']['fields']);
        [$status, $body] = $this->call($owner, 'POST', $base . '/allocations', [
            'charge_id' => $this->chargeOf('rent'), 'amount' => $this->egp(600000),
        ], [], 'credit-input-3');
        self::assertSame(422, $status, 'More than the credit.');
        self::assertSame('insufficient_credit', $body['error']['code']);
        [$status, $body] = $this->call($owner, 'POST', $base . '/allocations', [], [], 'credit-input-4');
        self::assertSame(400, $status);
        self::assertSame(['amount', 'charge_id'], array_keys($body['error']['details']['fields']));

        [$status, $body] = $this->call($owner, 'POST', $base . '/refunds', [
            'amount' => $this->egp(1000), 'paid_on' => '2999-01-01', 'method' => 'cash',
        ], [], 'credit-input-5');
        self::assertSame(400, $status);
        self::assertSame(['paid_on' => 'too_large'], $body['error']['details']['fields']);
        [$status, $body] = $this->call($owner, 'POST', $base . '/refunds', [
            'amount' => $this->egp(0), 'paid_on' => '2026-12-01', 'method' => 'cheque',
        ], [], 'credit-input-6');
        self::assertSame(400, $status);
        self::assertSame(['amount', 'method'], array_keys($body['error']['details']['fields']));

        $renter = $this->world->a->user('renter');
        foreach (['/allocations', '/refunds'] as $index => $tail) {
            [$status] = $this->call($renter, 'POST', $base . $tail, [
                'charge_id' => $this->chargeOf('rent'), 'amount' => $this->egp(1000),
                'paid_on' => '2026-12-01', 'method' => 'cash',
            ], [], 'credit-renter-' . $index);
            self::assertSame(403, $status);
        }
        [$status] = $this->call($owner, 'POST', $base . '/refunds', [
            'amount' => $this->egp(1000), 'paid_on' => '2026-12-01', 'method' => 'cash',
        ]);
        self::assertSame(400, $status, 'An Idempotency-Key is required.');
        self::assertSame(100000, $this->credit());
    }

    private function credit(): int
    {
        [, $body] = $this->call($this->world->a->user('owner'), 'GET', '/renters/' . $this->renter . '/credit');
        return $body['data']['credit']['amount'];
    }

    /** The public id of the renter's first charge of this type. */
    private function chargeOf(string $type): string
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'GET', '/charges', null, ['renter_id' => $this->renter]);
        foreach ($body['data'] as $charge) {
            if ($charge['type'] === $type) {
                return $charge['id'];
            }
        }
        self::fail('No ' . $type . ' charge.');
    }

    /** @return array{amount: int, currency: string} */
    private function egp(int $amount): array
    {
        return ['amount' => $amount, 'currency' => 'EGP'];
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
