<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

/**
 * Staff settle a contract's deposit (PLAN T7.1, DOMAIN §12): unpaid charges are paid from it, the rest goes back
 * as a refund tied to the contract, a finalized settlement never changes, and the owner can reverse it.
 */
final class DepositSettlementsTest extends DatabaseTestCase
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

    public function testAFinalizedSettlementPaysChargesRefundsTheRestAndOnlyAReversalUndoesIt(): void
    {
        $owner = $this->world->a->user('owner');
        $manager = $this->world->a->user('manager');
        $contract = $this->contract($this->renter, 'شقة 1');
        $deposit = $this->chargeOf($contract, 'deposit');
        $rent = $this->chargeOf($contract, 'rent');
        $payment = $this->pay($deposit, 1000000, 'dep-pay-1');
        $open = '/contracts/' . $contract . '/deposit-settlement';

        [$status, $body] = $this->call($manager, 'GET', '/contracts/' . $contract . '/deposit');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame(1000000, $body['data']['held']['amount']);
        self::assertSame(['contract_current'], $body['data']['warnings']);
        self::assertNull($body['data']['settlement']);
        [, $body] = $this->call($manager, 'GET', '/deposits');
        self::assertSame([[$contract, 1000000]], array_map(
            static fn (array $row): array => [$row['contract']['id'], $row['held']['amount']],
            $body['data']
        ));

        [$status, $body] = $this->call($manager, 'POST', $open, [], [], 'key-d1-00');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        self::assertSame('draft', $body['data']['status']);
        $settlement = $body['data']['id'];
        $path = '/deposit-settlements/' . $settlement;
        [$status, $body] = $this->call($manager, 'POST', $open, [], [], 'key-d2-00');
        self::assertSame([409, 'settlement_exists'], [$status, $body['error']['code']]);

        [$status, $body] = $this->call($manager, 'PUT', $path, [
            'settled_on' => '2026-12-02',
            'refund_method' => 'cash',
            'refund_reference' => 'R-9',
            'lines' => [
                ['type' => 'unpaid_charge', 'charge_id' => $rent],
                ['type' => 'damage', 'description' => 'كسر باب', 'amount' => $this->egp(100000)],
            ],
        ], [], 'key-d3-00');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame([1000000, 600000, 400000, 0], [
            $body['data']['held']['amount'], $body['data']['deductions']['amount'],
            $body['data']['refund']['amount'], $body['data']['shortfall']['amount'],
        ]);
        self::assertSame([500000, 500000], [
            $body['data']['lines'][0]['amount']['amount'], $body['data']['lines'][0]['applied']['amount'],
        ]);
        self::assertContains($rent, array_column($body['data']['open_charges'], 'id'));
        self::assertNotContains($deposit, array_column($body['data']['open_charges'], 'id'));

        [$status, $body] = $this->call($manager, 'POST', $path . '/finalize', [], [], 'key-d4-00');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame(['finalized', 400000, 0], [
            $body['data']['status'], $body['data']['refund']['amount'], $body['data']['shortfall']['amount'],
        ]);
        self::assertSame('posted', $body['data']['refund_transaction']['status']);
        self::assertSame('settled', $this->charge($rent)['status']);
        self::assertSame([['deposit_application', 'in', '500000'], ['refund', 'out', '400000']], array_map(
            static fn (array $row): array => array_values($row),
            $this->db->get_results($this->db->prepare(
                'SELECT kind, direction, amount FROM %i WHERE account_id = %d AND contract_id IS NOT NULL'
                    . " AND kind <> 'payment' ORDER BY id",
                $this->db->prefix . 'rm_transactions',
                $this->world->a->id
            ), ARRAY_A)
        ));
        self::assertSame(0, $this->credit(), 'A deposit refund is not a credit refund.');
        [$status] = $this->call($manager, 'POST', $path . '/finalize', [], [], 'key-d4-00');
        self::assertSame(200, $status, 'A repeated request is answered once.');

        [, $body] = $this->call($manager, 'GET', '/contracts/' . $contract . '/deposit');
        self::assertSame([0, 'finalized'], [$body['data']['held']['amount'], $body['data']['settlement']['status']]);
        [, $body] = $this->call($manager, 'GET', '/deposits');
        self::assertSame([], $body['data']);
        [$status, $body] = $this->call($manager, 'PUT', $path, [
            'lines' => [],
        ], [], 'key-d5-00');
        self::assertSame([409, 'settlement_not_draft'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($manager, 'POST', $path . '/finalize', [], [], 'key-d6-00');
        self::assertSame([409, 'settlement_not_draft'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($owner, 'POST', '/payments/' . $payment . '/reverse', [
            'reason' => 'خطأ', 'password' => self::PASSWORD,
        ], [], 'key-d7-00');
        self::assertSame([422, 'deposit_settled'], [$status, $body['error']['code']]);

        $reverse = ['reason' => 'خصم غلط', 'password' => self::PASSWORD];
        [$status] = $this->call($manager, 'POST', $path . '/reverse', $reverse, [], 'key-d8-00');
        self::assertSame(403, $status, 'Only the owner reverses.');
        [$status, $body] = $this->call($owner, 'POST', $path . '/reverse', [
            'reason' => 'خصم غلط', 'password' => 'wrong',
        ], [], 'key-d9-00');
        self::assertSame([422, 'password_incorrect'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($owner, 'POST', $path . '/reverse', $reverse, [], 'key-d10-00');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame(['reversed', 'خصم غلط'], [$body['data']['status'], $body['data']['reverse_reason']]);
        self::assertSame('reversed', $body['data']['refund_transaction']['status']);
        self::assertSame('open', $this->charge($rent)['status']);
        self::assertSame(2, $this->rowsWhere('rm_transactions', "kind = 'reversal'"));
        [, $body] = $this->call($manager, 'GET', '/contracts/' . $contract . '/deposit');
        self::assertSame([1000000, null], [$body['data']['held']['amount'], $body['data']['settlement']]);
        [$status, $body] = $this->call($owner, 'POST', $path . '/reverse', $reverse, [], 'key-d11-00');
        self::assertSame([409, 'settlement_not_finalized'], [$status, $body['error']['code']]);
        [$status] = $this->call($manager, 'POST', $open, [], [], 'key-d12-00');
        self::assertSame(201, $status, 'A reversed settlement frees the contract for a new one.');
        self::assertSame(0, $this->credit());
        foreach (['opened' => 2, 'edited' => 1, 'finalized' => 1, 'reversed' => 1] as $action => $count) {
            self::assertSame($count, $this->rowsWhere('rm_audit_log', "action = 'deposit_settlement." . $action . "'"));
        }
    }

    public function testDeductionsBeyondTheDepositLeaveAShortfallAndTheRestOfTheChargeOpen(): void
    {
        $manager = $this->world->a->user('manager');
        $contract = $this->contract($this->renter, 'شقة 2');
        $this->pay($this->chargeOf($contract, 'deposit'), 1000000, 'short-pay');
        $rents = $this->chargesOf($contract, 'rent');
        $settlement = $this->open($contract, 'settle-s1');
        $path = '/deposit-settlements/' . $settlement;
        [$status, $body] = $this->call($manager, 'PUT', $path, [
            'settled_on' => '2026-12-02',
            'lines' => [
                ['type' => 'other', 'description' => 'تنظيف', 'amount' => $this->egp(200000)],
                ['type' => 'unpaid_charge', 'charge_id' => $rents[0]],
                ['type' => 'unpaid_charge', 'charge_id' => $rents[1]],
                ['type' => 'unpaid_charge', 'charge_id' => $rents[2]],
            ],
        ], [], 'key-s2-00');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame([500000, 500000, 0], array_map(
            static fn (array $line): int => $line['applied']['amount'],
            array_slice($body['data']['lines'], 1)
        ), 'Unpaid charges come first, in line order.');
        [$status, $body] = $this->call($manager, 'POST', $path . '/finalize', [], [], 'key-s3-00');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame([0, 700000, null], [
            $body['data']['refund']['amount'],
            $body['data']['shortfall']['amount'],
            $body['data']['refund_transaction'],
        ]);
        self::assertSame(['settled', 'settled', 'open'], array_map(
            fn (string $id): string => $this->charge($id)['status'],
            array_slice($rents, 0, 3)
        ));
        self::assertSame(0, $this->rowsWhere('rm_transactions', "kind = 'refund'"));
        self::assertSame(2, $this->rowsWhere('rm_transactions', "kind = 'deposit_application'"));
    }

    public function testInputContractsAndWhoAsksAreChecked(): void
    {
        $owner = $this->world->a->user('owner');
        $contract = $this->contract($this->renter, 'شقة 3');
        $this->pay($this->chargeOf($contract, 'deposit'), 1000000, 'input-pay-1');
        $other = $this->renterRow('سعيد');
        $foreign = $this->chargeOf($this->contract($other, 'شقة 4'), 'rent');
        $rent = $this->chargeOf($contract, 'rent');
        $settlement = $this->open($contract, 'settle-i1');
        $path = '/deposit-settlements/' . $settlement;

        [$status, $body] = $this->call($owner, 'PUT', $path, [
            'settled_on' => '2999-01-01',
            'refund_method' => 'cheque',
            'lines' => [
                ['type' => 'fine', 'amount' => $this->egp(1)],
                ['type' => 'damage'],
                ['type' => 'damage', 'amount' => $this->egp(1), 'charge_id' => $rent],
                ['type' => 'unpaid_charge', 'charge_id' => $rent, 'amount' => $this->egp(1)],
                'x',
            ],
        ], [], 'key-i2-00');
        self::assertSame(400, $status);
        self::assertSame([
            'lines.0.type' => 'not_allowed', 'lines.1.amount' => 'required', 'lines.2.charge_id' => 'not_allowed',
            'lines.3.amount' => 'not_allowed', 'lines.4' => 'invalid', 'refund_method' => 'not_allowed',
        ], $body['error']['details']['fields']);
        [$status, $body] = $this->call($owner, 'PUT', $path, [
            'settled_on' => '2999-01-01',
            'lines' => [
                ['type' => 'unpaid_charge', 'charge_id' => $foreign],
                ['type' => 'unpaid_charge', 'charge_id' => $this->chargeOf($contract, 'deposit')],
                ['type' => 'unpaid_charge', 'charge_id' => $rent],
                ['type' => 'unpaid_charge', 'charge_id' => $rent],
                ['type' => 'damage', 'amount' => ['amount' => 1, 'currency' => 'USD']],
            ],
        ], [], 'key-i3-00');
        self::assertSame(400, $status);
        self::assertSame([
            'lines.0.charge_id' => 'not_found', 'lines.1.charge_id' => 'not_open',
            'lines.3.charge_id' => 'duplicate', 'lines.4.amount' => 'currency_mismatch', 'settled_on' => 'too_large',
        ], $body['error']['details']['fields']);

        [$status, $body] = $this->call($owner, 'POST', $path . '/finalize', [], [], 'key-i4-00');
        self::assertSame(400, $status);
        self::assertSame(['settled_on' => 'required'], $body['error']['details']['fields']);
        $this->call($owner, 'PUT', $path, ['settled_on' => '2026-12-02', 'lines' => []], [], 'key-i5-00');
        [$status, $body] = $this->call($owner, 'POST', $path . '/finalize', [], [], 'key-i6-00');
        self::assertSame(400, $status, 'A refund needs to say how it was paid.');
        self::assertSame(['refund_method' => 'required'], $body['error']['details']['fields']);
        self::assertSame(0, $this->rowsWhere('rm_transactions', "kind IN ('refund', 'deposit_application')"));

        [, $body] = $this->call($owner, 'POST', '/units', ['name' => 'شقة 5', 'type' => 'apartment']);
        [, $body] = $this->call($owner, 'POST', '/contracts', [
            'unit_id' => $body['data']['id'], 'renter_id' => $this->renter, 'start_date' => '2027-01-01',
            'end_date' => '2027-12-31', 'rent' => $this->egp(500000), 'frequency' => 1,
        ]);
        $draft = '/contracts/' . $body['data']['id'] . '/deposit-settlement';
        [$status, $body] = $this->call($owner, 'POST', $draft, [], [], 'key-i7-00');
        self::assertSame([422, 'contract_not_settleable'], [$status, $body['error']['code']]);

        $renter = $this->world->a->user('renter');
        foreach ([['GET', '/deposits'], ['GET', $path], ['GET', '/contracts/' . $contract . '/deposit']] as $call) {
            [$status] = $this->call($renter, $call[0], $call[1]);
            self::assertSame(403, $status, $call[1]);
        }
        [$status] = $this->call($renter, 'POST', $path . '/finalize', [], [], 'key-i8-00');
        self::assertSame(403, $status);
        [$status] = $this->call($owner, 'POST', $path . '/finalize');
        self::assertSame(400, $status, 'An Idempotency-Key is required.');
    }

    public function testARenewalThatKeepsTheDepositTakesItOver(): void
    {
        $owner = $this->world->a->user('owner');
        $old = $this->contract($this->renter, 'شقة 6');
        $this->pay($this->chargeOf($old, 'deposit'), 1000000, 'renew-pay');
        [$status, $body] = $this->call($owner, 'POST', '/contracts/' . $old . '/renew', [
            'keep_deposit' => true, 'start_date' => '2028-01-01', 'end_date' => '2028-12-31',
            'rent' => $this->egp(550000), 'frequency' => 1,
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $new = $body['data']['id'];
        [$status, $body] = $this->call($owner, 'POST', '/contracts/' . $new . '/activate', [], [], 'renew-act');
        self::assertSame(200, $status, (string) wp_json_encode($body));

        [, $body] = $this->call($owner, 'GET', '/contracts/' . $old . '/deposit');
        self::assertSame([0, $new], [$body['data']['held']['amount'], $body['data']['moved_to']['id']]);
        [, $body] = $this->call($owner, 'GET', '/contracts/' . $new . '/deposit');
        self::assertSame(1000000, $body['data']['held']['amount']);
        [, $body] = $this->call($owner, 'GET', '/deposits');
        self::assertSame([[$new, 1000000]], array_map(
            static fn (array $row): array => [$row['contract']['id'], $row['held']['amount']],
            $body['data']
        ));
        $oldOpen = '/contracts/' . $old . '/deposit-settlement';
        [$status, $body] = $this->call($owner, 'POST', $oldOpen, [], [], 'key-renew-1-00');
        self::assertSame([422, 'deposit_transferred'], [$status, $body['error']['code']]);

        $settlement = $this->open($new, 'renew-open-2');
        $path = '/deposit-settlements/' . $settlement;
        $this->call($owner, 'PUT', $path, [
            'settled_on' => '2026-12-02', 'refund_method' => 'bank_transfer', 'lines' => [],
        ], [], 'key-renew-3-00');
        [$status, $body] = $this->call($owner, 'POST', $path . '/finalize', [], [], 'key-renew-4-00');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame([1000000, 1000000], [$body['data']['held']['amount'], $body['data']['refund']['amount']]);
        self::assertSame(0, $this->credit());
    }

    private function open(string $contract, string $key): string
    {
        [$status, $body] = $this->call(
            $this->world->a->user('owner'),
            'POST',
            '/contracts/' . $contract . '/deposit-settlement',
            [],
            [],
            $key
        );
        self::assertSame(201, $status, (string) wp_json_encode($body));
        return $body['data']['id'];
    }

    /** Records a payment that goes only to the given charge and returns its public id. */
    private function pay(string $charge, int $amount, string $key): string
    {
        [$status, $body] = $this->call($this->world->a->user('owner'), 'POST', '/payments', [
            'renter_id' => $this->renter, 'amount' => $this->egp($amount), 'received_on' => '2026-12-01',
            'method' => 'cash', 'allocations' => [['charge_id' => $charge, 'amount' => $this->egp($amount)]],
        ], [], $key);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        return $body['data']['id'];
    }

    private function credit(): int
    {
        [, $body] = $this->call($this->world->a->user('owner'), 'GET', '/renters/' . $this->renter . '/credit');
        return $body['data']['credit']['amount'];
    }

    /** @return array<string, mixed> */
    private function charge(string $publicId): array
    {
        foreach ([$this->renter] as $renter) {
            [, $body] = $this->call($this->world->a->user('owner'), 'GET', '/charges', null, [
                'renter_id' => $renter, 'per_page' => '100',
            ]);
            foreach ($body['data'] as $charge) {
                if ($charge['id'] === $publicId) {
                    return $charge;
                }
            }
        }
        self::fail('Charge ' . $publicId . ' not found.');
    }

    private function chargeOf(string $contract, string $type): string
    {
        return $this->chargesOf($contract, $type)[0];
    }

    /** @return list<string> public ids of the contract's charges of this type, by due date */
    private function chargesOf(string $contract, string $type): array
    {
        $rows = $this->db->get_col($this->db->prepare(
            'SELECT ch.public_id FROM %i ch JOIN %i c ON c.id = ch.contract_id WHERE c.public_id = %s'
                . ' AND ch.type = %s ORDER BY ch.due_date, ch.id',
            $this->db->prefix . 'rm_charges',
            $this->db->prefix . 'rm_contracts',
            $contract,
            $type
        ));
        self::assertNotEmpty($rows, 'No ' . $type . ' charge.');
        return array_map('strval', $rows);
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
            'end_date' => '2027-12-31', 'rent' => $this->egp(500000), 'frequency' => 1,
            'deposit' => $this->egp(1000000),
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
