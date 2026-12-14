<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

/** Manual payments, charges list and renter credit over HTTP (PLAN T5.2). */
final class PaymentsTest extends DatabaseTestCase
{
    private World $world;
    private string $renter;
    private string $other;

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
            ['renter_id' => (int) $this->db->get_var($this->db->prepare(
                'SELECT id FROM %i WHERE public_id = %s',
                $this->db->prefix . 'rm_renters',
                $this->renter
            ))],
            ['id' => $this->world->a->memberships['renter']]
        );
        $this->other = $this->renterRow('سامي');
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testAPaymentPaysTheOldestChargesFirstAndADoubleSubmitPostsOnce(): void
    {
        $owner = $this->world->a->user('owner');
        $this->contract($this->renter);
        $payment = $this->payment($this->renter, 1200000);

        [$status, $body] = $this->call($owner, 'POST', '/payments', $payment, [], 'payment-key-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $paid = $body['data'];
        self::assertSame('posted', $paid['status']);
        self::assertSame(['id' => $this->renter, 'name' => 'منى'], $paid['renter']);
        self::assertSame(['amount' => 1200000, 'currency' => 'EGP'], $paid['allocated']);
        self::assertSame(0, $paid['unallocated']['amount']);
        self::assertSame(['deposit', 'rent'], array_column(array_column($paid['allocations'], 'charge'), 'type'));
        self::assertSame([1000000, 200000], array_column(array_column($paid['allocations'], 'amount'), 'amount'));

        [$status, $body] = $this->call($owner, 'POST', '/payments', $payment, [], 'payment-key-1');
        self::assertSame(201, $status, 'The same key replays the first answer.');
        self::assertSame($paid['id'], $body['data']['id']);
        self::assertSame(1, $this->rows('transactions'), 'A double submit posts one payment.');
        $other = $this->payment($this->renter, 1);
        [$status, $body] = $this->call($owner, 'POST', '/payments', $other, [], 'payment-key-1');
        self::assertSame(409, $status);
        self::assertSame('idempotency_key_reused', $body['error']['code']);

        [$status, $body] = $this->call($owner, 'GET', '/charges', null, ['renter_id' => $this->renter]);
        self::assertSame(200, $status);
        self::assertSame(['settled', 'open'], [$body['data'][0]['status'], $body['data'][1]['status']]);
        self::assertSame(300000, $body['data'][1]['remaining']['amount']);
        self::assertSame(13, $body['meta']['total']);

        [$status, $body] = $this->call($owner, 'GET', '/payments/' . $paid['id']);
        self::assertSame(200, $status);
        self::assertSame($paid, $body['data']);
        self::assertSame(1, $this->audits('payment.recorded'));
    }

    public function testASplitPaysTheNamedChargesAndTheRestIsCredit(): void
    {
        $manager = $this->world->a->user('manager');
        $this->contract($this->renter);
        [, $body] = $this->call($manager, 'GET', '/charges', null, ['renter_id' => $this->renter, 'status' => 'open']);
        $march = $body['data'][3]['id'];

        $payment = $this->payment($this->renter, 300000) + ['allocations' => [
            ['charge_id' => $march, 'amount' => ['amount' => 200000, 'currency' => 'EGP']],
        ], 'reference' => 'INSTA-123'];
        [$status, $body] = $this->call($manager, 'POST', '/payments', $payment, [], 'payment-key-2');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        self::assertSame([$march], array_column(array_column($body['data']['allocations'], 'charge'), 'id'));
        self::assertSame(100000, $body['data']['unallocated']['amount']);
        self::assertSame('INSTA-123', $body['data']['reference']);

        [$status, $body] = $this->call($manager, 'GET', '/renters/' . $this->renter . '/credit');
        self::assertSame(200, $status);
        self::assertSame(['credit' => ['amount' => 100000, 'currency' => 'EGP']], $body['data']);
        [$status, $body] = $this->call($manager, 'GET', '/renters/' . $this->other . '/credit');
        self::assertSame(['amount' => 0, 'currency' => 'EGP'], $body['data']['credit']);

        $empty = $this->payment($this->other, 50000) + ['allocations' => []];
        [$status, $body] = $this->call($manager, 'POST', '/payments', $empty, [], 'payment-key-3');
        self::assertSame(201, $status, 'An empty split keeps the whole payment as credit.');
        self::assertSame([], $body['data']['allocations']);
    }

    public function testInvalidPaymentsAreRefused(): void
    {
        $owner = $this->world->a->user('owner');
        $this->contract($this->renter);
        [, $body] = $this->call($owner, 'GET', '/charges', null, ['renter_id' => $this->renter]);
        $deposit = $body['data'][0]['id'];

        [$status] = $this->call($owner, 'POST', '/payments', $this->payment($this->renter, 1000));
        self::assertSame(400, $status, 'Recording a payment needs an Idempotency-Key.');
        [$status, $body] = $this->call($owner, 'POST', '/payments', ['amount' => 5], [], 'bad-payment-1');
        self::assertSame(400, $status);
        self::assertSame([
            'amount' => 'invalid', 'method' => 'required', 'received_on' => 'required', 'renter_id' => 'required',
        ], $body['error']['details']['fields']);

        [$status, $body] = $this->call($owner, 'POST', '/payments', [
            'renter_id' => strtoupper(str_repeat('Z', 26)), 'amount' => ['amount' => 100, 'currency' => 'USD'],
            'received_on' => '2999-01-01', 'method' => 'cheque', 'allocations' => [
                ['charge_id' => strtoupper(str_repeat('Y', 26)), 'amount' => ['amount' => 0, 'currency' => 'EGP']],
                'x',
            ],
        ], [], 'bad-payment-2');
        self::assertSame(400, $status);
        self::assertSame([
            'allocations.0.amount' => 'too_small', 'allocations.1' => 'invalid', 'method' => 'not_allowed',
        ], $body['error']['details']['fields']);

        [$status, $body] = $this->call($owner, 'POST', '/payments', [
            'renter_id' => strtoupper(str_repeat('Z', 26)), 'amount' => ['amount' => 100, 'currency' => 'USD'],
            'received_on' => '2999-01-01', 'method' => 'cash', 'allocations' => [
                ['charge_id' => strtoupper(str_repeat('Y', 26)), 'amount' => ['amount' => 5, 'currency' => 'EGP']],
            ],
        ], [], 'bad-payment-3');
        self::assertSame(400, $status);
        self::assertSame([
            'allocations.0.charge_id' => 'not_found', 'amount' => 'currency_mismatch', 'received_on' => 'too_large',
            'renter_id' => 'not_found',
        ], $body['error']['details']['fields']);

        $tooMuch = $this->payment($this->renter, 1000) + ['allocations' => [
            ['charge_id' => $deposit, 'amount' => ['amount' => 2000, 'currency' => 'EGP']],
        ]];
        [$status, $body] = $this->call($owner, 'POST', '/payments', $tooMuch, [], 'bad-payment-4');
        self::assertSame(422, $status);
        self::assertSame('allocation_exceeds_transaction', $body['error']['code']);

        $elsewhere = $this->payment($this->other, 1000) + ['allocations' => [
            ['charge_id' => $deposit, 'amount' => ['amount' => 1000, 'currency' => 'EGP']],
        ]];
        [$status, $body] = $this->call($owner, 'POST', '/payments', $elsewhere, [], 'bad-payment-5');
        self::assertSame(422, $status);
        self::assertSame('allocation_other_renter', $body['error']['code']);
        self::assertSame(0, $this->rows('transactions'), 'Nothing refused is stored.');
    }

    public function testARenterSeesOnlyTheirOwnMoneyAndCannotRecordPayments(): void
    {
        $owner = $this->world->a->user('owner');
        $renter = $this->world->a->user('renter');
        $this->contract($this->renter);
        $this->contract($this->other);
        [, $mine] = $this->call($owner, 'POST', '/payments', $this->payment($this->renter, 1000), [], 'own-pay-1');
        [, $theirs] = $this->call($owner, 'POST', '/payments', $this->payment($this->other, 1000), [], 'own-pay-2');

        $own = $this->payment($this->renter, 1000);
        [$status, $body] = $this->call($renter, 'POST', '/payments', $own, [], 'own-pay-3');
        self::assertSame(403, $status);
        self::assertSame('permission_denied', $body['error']['code']);

        [$status, $body] = $this->call($renter, 'GET', '/charges');
        self::assertSame(200, $status);
        self::assertSame(13, $body['meta']['total'], 'Only the renter\'s own charges.');
        [$status, $body] = $this->call($renter, 'GET', '/charges', null, ['renter_id' => $this->other]);
        self::assertSame([200, 0], [$status, $body['meta']['total']]);

        [$status] = $this->call($renter, 'GET', '/payments/' . $mine['data']['id']);
        self::assertSame(200, $status);
        [$status] = $this->call($renter, 'GET', '/payments/' . $theirs['data']['id']);
        self::assertSame(404, $status);
        [$status] = $this->call($renter, 'GET', '/renters/' . $this->renter . '/credit');
        self::assertSame(200, $status);
        [$status] = $this->call($renter, 'GET', '/renters/' . $this->other . '/credit');
        self::assertSame(404, $status);
        [$status] = $this->call(null, 'GET', '/charges');
        self::assertSame(401, $status);
    }

    private function renterRow(string $name): string
    {
        $publicId = strtoupper(substr(bin2hex(random_bytes(13)), 0, 26));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_renters', [
            'account_id' => $this->world->a->id, 'public_id' => $publicId, 'party_type' => 'individual',
            'full_name' => $name, 'created_at' => $now, 'updated_at' => $now,
        ]);
        return $publicId;
    }

    /** An active one-year contract for the renter: a 10,000 EGP deposit and 5,000 EGP a month from 2027. */
    private function contract(string $renter): void
    {
        static $unit = 0;
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'POST', '/units', ['name' => 'وحدة ' . (++$unit), 'type' => 'apartment']);
        [$status, $body] = $this->call($owner, 'POST', '/contracts', [
            'unit_id' => $body['data']['id'], 'renter_id' => $renter, 'start_date' => '2027-01-01',
            'end_date' => '2027-12-31', 'rent' => ['amount' => 500000, 'currency' => 'EGP'], 'frequency' => 1,
            'deposit' => ['amount' => 1000000, 'currency' => 'EGP'],
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        [$status] = $this->call(
            $owner,
            'POST',
            '/contracts/' . $body['data']['id'] . '/activate',
            [],
            [],
            'activate-' . $unit . '-' . bin2hex(random_bytes(4))
        );
        self::assertSame(200, $status);
    }

    /** @return array<string, mixed> */
    private function payment(string $renter, int $amount): array
    {
        return [
            'renter_id' => $renter, 'amount' => ['amount' => $amount, 'currency' => 'EGP'],
            'received_on' => '2026-12-01', 'method' => 'instapay',
        ];
    }

    private function rows(string $table): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d',
            $this->db->prefix . 'rm_' . $table,
            $this->world->a->id
        ));
    }

    private function audits(string $action): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d AND action = %s',
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id,
            $action
        ));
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
