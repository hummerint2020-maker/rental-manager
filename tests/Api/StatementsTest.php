<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Http\StreamedRestResponse;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

/**
 * The renter statement (PLAN T5.8): a balance that, for any range, equals the charges less what was allocated to
 * them and what was waived, with CSV and PDF copies, and a renter who sees only their own.
 */
final class StatementsTest extends DatabaseTestCase
{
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
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testTheStatementBalancesForAnyRange(): void
    {
        $owner = $this->world->a->user('owner');
        $manager = $this->world->a->user('manager');
        $contract = $this->contract($this->renter, 'شقة 7');
        [$status] = $this->call($owner, 'POST', '/payments', [
            'renter_id' => $this->renter, 'amount' => $this->egp(1200000), 'received_on' => '2026-12-01',
            'method' => 'cash',
        ], [], 'statement-pay-1');
        self::assertSame(201, $status);
        [$status] = $this->call($manager, 'POST', '/charges', [
            'contract_id' => $contract, 'type' => 'utility', 'amount' => $this->egp(75050), 'due_date' => '2027-02-10',
            'description' => 'مياه',
        ], [], 'statement-charge-1');
        self::assertSame(201, $status);
        [$status] = $this->call($manager, 'POST', '/charges/' . $this->chargeOf('rent') . '/waive', [
            'reason' => 'خصم بالاتفاق',
        ], [], 'statement-waive-1');
        self::assertSame(200, $status);
        $base = '/renters/' . $this->renter . '/statement';

        [$status, $body] = $this->call($manager, 'GET', $base, null, ['to' => '2027-12-31']);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        $all = $body['data'];
        self::assertSame([null, '2027-12-31', 0], [$all['from'], $all['to'], $all['opening_balance']['amount']]);
        self::assertSame($this->expectedBalance(), $all['closing_balance']['amount']);
        self::assertSame(
            ['payment', 1200000, '2026-12-01'],
            [$all['lines'][0]['kind'], $all['lines'][0]['credit']['amount'], $all['lines'][0]['date']]
        );
        self::assertSame(['deposit', 'rent'], array_column($all['lines'][0]['charges'], 'type'));
        $kinds = array_count_values(array_column($all['lines'], 'kind'));
        self::assertSame(['payment' => 1, 'waiver' => 1, 'charge' => 14], $kinds);
        $this->assertRunsFrom($all);

        [$status, $body] = $this->call($owner, 'GET', $base, null, ['from' => '2027-01-01', 'to' => '2027-03-31']);
        self::assertSame(200, $status);
        $quarter = $body['data'];
        self::assertSame(-1500000, $quarter['opening_balance']['amount'], 'The payment and the waiver came before.');
        self::assertSame(1075050, $quarter['closing_balance']['amount']);
        self::assertSame(2575050, $quarter['total_debit']['amount']);
        self::assertSame(['charge'], array_values(array_unique(array_column($quarter['lines'], 'kind'))));
        self::assertSame([], $quarter['pending']);
        $this->assertRunsFrom($quarter);

        [$status, $body] = $this->call($owner, 'GET', $base, null, ['from' => '2027-04-01', 'to' => '2027-03-31']);
        self::assertSame(400, $status);
        self::assertSame(['to' => 'too_small'], $body['error']['details']['fields']);
        [$status, $body] = $this->call($owner, 'GET', $base, null, ['from' => '2027-02-30']);
        self::assertSame(400, $status);
        self::assertSame(['from'], array_keys($body['error']['details']['fields']));

        [$file, $csv] = $this->file($owner, $base . '/csv', ['from' => '2027-01-01', 'to' => '2027-03-31']);
        self::assertSame('text/csv; charset=utf-8', $file->mime);
        self::assertStringStartsWith("\u{FEFF}", $csv);
        self::assertStringContainsString('مياه', $csv);
        self::assertStringContainsString(',25750.50,0.00,10750.50', $csv);
        [$file, $pdf] = $this->file($owner, $base . '/pdf', ['to' => '2027-03-31']);
        self::assertSame('application/pdf', $file->mime);
        self::assertStringStartsWith('%PDF-', $pdf);
    }

    public function testARenterSeesOnlyTheirOwnStatement(): void
    {
        $this->contract($this->renter, 'شقة 8');
        $other = $this->renterRow('سعيد');
        $renter = $this->world->a->user('renter');

        [$status, $body] = $this->call($renter, 'GET', '/renters/' . $this->renter . '/statement', null, [
            'to' => '2027-01-31',
        ]);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame(1500000, $body['data']['closing_balance']['amount']);
        [, $csv] = $this->file($renter, '/renters/' . $this->renter . '/statement/csv', []);
        self::assertStringContainsString('الرصيد في نهاية الفترة', $csv, 'The account writes documents in Arabic.');
        foreach (['', '/csv', '/pdf'] as $tail) {
            [$status, $body] = $this->call($renter, 'GET', '/renters/' . $other . '/statement' . $tail);
            self::assertSame([404, 'not_found'], [$status, $body['error']['code']], $tail);
        }
        [$status] = $this->call($this->world->a->user('owner'), 'GET', '/renters/' . $other . '/statement');
        self::assertSame(200, $status, 'Staff see any renter of the account.');
        [$status] = $this->call(null, 'GET', '/renters/' . $this->renter . '/statement');
        self::assertSame(401, $status);
        [$status] = $this->call($renter, 'GET', '/renters/01ZZZZZZZZZZZZZZZZZZZZZZZZ/statement');
        self::assertSame(404, $status);
    }

    /** Σ charges − Σ live allocations − Σ waivers, read straight from the tables. */
    private function expectedBalance(): int
    {
        $renter = $this->renterId($this->renter);
        $charges = (int) $this->db->get_var($this->db->prepare(
            "SELECT COALESCE(SUM(amount), 0) - COALESCE(SUM(CASE WHEN status = 'waived' THEN waived_amount END), 0)"
                . " FROM %i WHERE account_id = %d AND renter_id = %d AND status <> 'cancelled'",
            $this->db->prefix . 'rm_charges',
            $this->world->a->id,
            $renter
        ));
        $allocated = (int) $this->db->get_var($this->db->prepare(
            'SELECT COALESCE(SUM(a.amount), 0) FROM %i a JOIN %i t ON t.id = a.transaction_id'
                . ' WHERE a.account_id = %d AND t.renter_id = %d AND a.reversed_at IS NULL',
            $this->db->prefix . 'rm_allocations',
            $this->db->prefix . 'rm_transactions',
            $this->world->a->id,
            $renter
        ));
        return $charges - $allocated;
    }

    /** @param array<string, mixed> $statement */
    private function assertRunsFrom(array $statement): void
    {
        $balance = $statement['opening_balance']['amount'];
        foreach ($statement['lines'] as $line) {
            $balance += ($line['debit']['amount'] ?? 0) - ($line['credit']['amount'] ?? 0);
            self::assertSame($balance, $line['balance']['amount']);
        }
        self::assertSame($statement['closing_balance']['amount'], $balance);
    }

    /**
     * @param array<string, string> $query
     * @return array{0: \RentalManager\Kernel\Http\FileResponse, 1: string}
     */
    private function file(int $user, string $path, array $query): array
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
