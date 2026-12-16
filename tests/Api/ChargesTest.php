<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

/** Staff add charges by hand and waive what is left on one, never on a deposit (PLAN T5.7). */
final class ChargesTest extends DatabaseTestCase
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

    public function testStaffAddAChargeToAContractThatTheRenterThenSees(): void
    {
        $manager = $this->world->a->user('manager');
        $contract = $this->contract($this->renter, 'شقة 4');
        $add = [
            'contract_id' => $contract, 'type' => 'utility', 'amount' => $this->egp(75050),
            'due_date' => '2027-02-10', 'description' => 'فاتورة كهرباء يناير',
        ];
        [$status, $body] = $this->call($manager, 'POST', '/charges', $add, [], 'charge-add-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $charge = $body['data'];
        self::assertSame(
            ['utility', 'open', '2027-02-10', 75050, 75050, 'فاتورة كهرباء يناير', null],
            [
                $charge['type'], $charge['status'], $charge['due_date'], $charge['amount']['amount'],
                $charge['remaining']['amount'], $charge['description'], $charge['waived'],
            ]
        );
        $row = $this->db->get_row($this->db->prepare(
            'SELECT contract_id, unit_id, grace_days FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_charges',
            $charge['id']
        ), ARRAY_A);
        self::assertIsArray($row);
        self::assertNotNull($row['contract_id']);
        self::assertNotNull($row['unit_id']);
        [$status] = $this->call($manager, 'POST', '/charges', $add, [], 'charge-add-1');
        self::assertSame(201, $status, 'A repeated request is answered once.');
        self::assertSame(1, $this->rowsWhere('rm_charges', "type = 'utility'"));
        self::assertSame(1, $this->rowsWhere('rm_audit_log', "action = 'charge.added'"));

        [, $body] = $this->call($this->world->a->user('renter'), 'GET', '/charges');
        self::assertContains($charge['id'], array_column($body['data'], 'id'));

        [$status, $body] = $this->call($manager, 'POST', '/charges', ['type' => 'rent'] + $add, [], 'charge-add-2');
        self::assertSame(400, $status);
        self::assertSame(['type' => 'not_allowed'], $body['error']['details']['fields']);
        $draft = $this->contract($this->renter, 'شقة 5', false);
        [$status, $body] = $this->call($manager, 'POST', '/charges', [
            'contract_id' => $draft, 'amount' => $this->egp(1000, 'USD'),
        ] + $add, [], 'charge-add-3');
        self::assertSame(400, $status);
        self::assertSame(
            ['amount' => 'currency_mismatch', 'contract_id' => 'not_allowed'],
            $body['error']['details']['fields']
        );
        [$status, $body] = $this->call($manager, 'POST', '/charges', [
            'contract_id' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ',
        ] + $add, [], 'charge-add-4');
        self::assertSame(['contract_id' => 'not_found'], $body['error']['details']['fields']);
        [$status, $body] = $this->call($manager, 'POST', '/charges', [], [], 'charge-add-5');
        self::assertSame(400, $status);
        $fields = array_keys($body['error']['details']['fields']);
        self::assertSame(['amount', 'contract_id', 'due_date', 'type'], $fields);
        [$status] = $this->call($this->world->a->user('renter'), 'POST', '/charges', $add, [], 'charge-add-6');
        self::assertSame(403, $status);
        [$status] = $this->call($manager, 'POST', '/charges', $add);
        self::assertSame(400, $status, 'An Idempotency-Key is required.');
    }

    public function testWaivingForgivesWhatIsLeftButNeverADeposit(): void
    {
        $owner = $this->world->a->user('owner');
        $manager = $this->world->a->user('manager');
        $this->contract($this->renter, 'شقة 4');
        // 1,200,000 pays the 1,000,000 deposit and 200,000 of the first month's 500,000 rent.
        [, $body] = $this->call($owner, 'POST', '/payments', [
            'renter_id' => $this->renter, 'amount' => $this->egp(1200000), 'received_on' => '2026-12-01',
            'method' => 'cash',
        ], [], 'charge-pay-1');
        $payment = $body['data']['id'];
        $rent = $this->chargeOf('rent');
        $deposit = $this->chargeOf('deposit', false);

        [$status, $body] = $this->call($manager, 'POST', '/charges/' . $rent . '/waive', [
            'reason' => 'خصم بالاتفاق',
        ], [], 'charge-waive-1');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame(
            ['waived', 300000, 'خصم بالاتفاق', 200000],
            [$body['data']['status'], $body['data']['waived']['amount'], $body['data']['waive_reason'],
                $body['data']['paid']['amount']]
        );
        self::assertSame(1, $this->rowsWhere('rm_audit_log', "action = 'charge.waived'"));

        [$status, $body] = $this->call($manager, 'POST', '/charges/' . $rent . '/waive', [
            'reason' => 'مرة أخرى',
        ], [], 'charge-waive-2');
        self::assertSame([422, 'charge_not_open'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($manager, 'POST', '/charges/' . $deposit . '/waive', [
            'reason' => 'لا',
        ], [], 'charge-waive-3');
        self::assertSame([422, 'deposit_not_waivable'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($manager, 'POST', '/charges/' . $this->chargeOf('rent') . '/waive', [
            'reason' => str_repeat('x', 501),
        ], [], 'charge-waive-4');
        self::assertSame(['reason' => 'too_long'], $body['error']['details']['fields']);
        [$status] = $this->call($this->world->a->user('renter'), 'POST', '/charges/' . $rent . '/waive', [
            'reason' => 'x',
        ], [], 'charge-waive-5');
        self::assertSame(403, $status);

        [$status, $body] = $this->call($owner, 'POST', '/payments/' . $payment . '/reverse', [
            'reason' => 'خطأ', 'password' => self::PASSWORD,
        ], [], 'charge-reverse-1');
        self::assertSame([422, 'reversal_waived_charge'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($owner, 'POST', '/payments', [
            'renter_id' => $this->renter, 'amount' => $this->egp(1000), 'received_on' => '2026-12-01',
            'method' => 'cash', 'allocations' => [['charge_id' => $rent, 'amount' => $this->egp(1000)]],
        ], [], 'charge-pay-2');
        self::assertSame([422, 'charge_closed'], [$status, $body['error']['code']]);
    }

    /** The public id of the renter's first charge of this type, open ones only unless told otherwise. */
    private function chargeOf(string $type, bool $openOnly = true): string
    {
        $owner = $this->world->a->user('owner');
        $query = ['renter_id' => $this->renter] + ($openOnly ? ['status' => 'open'] : []);
        [, $body] = $this->call($owner, 'GET', '/charges', null, $query);
        foreach ($body['data'] as $charge) {
            if ($charge['type'] === $type) {
                return $charge['id'];
            }
        }
        self::fail('No ' . $type . ' charge.');
    }

    /** @return array{amount: int, currency: string} */
    private function egp(int $amount, string $currency = 'EGP'): array
    {
        return ['amount' => $amount, 'currency' => $currency];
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

    private function renterId(string $publicId): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT id FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_renters',
            $publicId
        ));
    }

    /** A one-year contract, active unless told otherwise, on a new unit: a 10,000 EGP deposit and 5,000 EGP a month from 2027. */
    private function contract(string $renter, string $unitName, bool $activate = true): string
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
        if (!$activate) {
            return $id;
        }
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
