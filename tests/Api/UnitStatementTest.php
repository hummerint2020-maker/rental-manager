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

/** GET /units/{id}/statement (PLAN T10.3): a unit's year of income, expenses, net and let days. */
final class UnitStatementTest extends DatabaseTestCase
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

    public function testTheStatementFollowsTheUnitsLedgerAndExpenses(): void
    {
        $owner = $this->world->a->user('owner');
        $renter = $this->renterRow('سارة');
        $start = $this->today->modify('first day of -2 months');
        [$unit, $contract] = $this->contract($renter, 'شقة 1', $start, $this->today->modify('+60 days'));
        $other = $this->renterRow('عمر');
        $this->contract($other, 'شقة 2', $start, $this->today->modify('+60 days'));
        foreach ([[$renter, 1500000], [$other, 1500000]] as $i => [$payer, $amount]) {
            [$status, $body] = $this->post($owner, '/payments', [
                'renter_id' => $payer, 'amount' => ['amount' => $amount, 'currency' => 'EGP'],
                'received_on' => $this->today->format('Y-m-d'), 'method' => 'cash',
            ], 'unit-pay-' . $i);
            self::assertSame(201, $status, (string) wp_json_encode($body));
        }
        $this->expense($unit, 120000, null);
        $this->expense($unit, 999900, gmdate('Y-m-d H:i:s'));

        $year = (int) $this->today->format('Y');
        [$status, $body] = $this->call($this->world->a->user('manager'), '/units/' . $unit . '/statement');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        $data = $body['data'];
        self::assertSame($year, $data['year']);
        self::assertSame('شقة 1', $data['unit']['name']);
        self::assertCount(12, $data['rows']);
        $month = (int) $this->today->format('n') - 1;
        $row = $data['rows'][$month];
        self::assertSame(500000, $row['collected']['amount'], 'The deposit is not income.');
        self::assertSame(120000, $row['expenses']['amount'], 'A deleted expense does not count.');
        self::assertSame(380000, $row['net']['amount']);
        self::assertSame((int) $this->today->format('j'), $row['days']);
        self::assertSame($row['days'], $row['occupied_days']);

        $expected = 0;
        foreach ($this->rentDueDates($contract) as $due) {
            $expected += str_starts_with($due, (string) $year) ? 500000 : 0;
        }
        self::assertSame($expected, $data['total']['expected']['amount'], 'Only this unit counts.');
        $letFrom = max($start, new DateTimeImmutable($year . '-01-01', $this->today->getTimezone()));
        self::assertSame((int) $letFrom->diff($this->today)->days + 1, $data['total']['occupied_days']);

        [, $body] = $this->call($owner, '/units/' . $unit . '/statement', ['year' => (string) ($year - 1)]);
        self::assertSame($year - 1, $body['data']['year']);
        foreach ([['1999', 'too_small'], ['abc', 'invalid']] as [$value, $code]) {
            [$status, $body] = $this->call($owner, '/units/' . $unit . '/statement', ['year' => $value]);
            self::assertSame([400, $code], [$status, $body['error']['details']['fields']['year'] ?? null]);
        }
        self::assertSame(404, $this->call($owner, '/units/not-a-unit/statement')[0]);

        [$file, $csv] = $this->file($owner, '/units/' . $unit . '/statement/csv');
        self::assertSame('text/csv; charset=utf-8', $file->mime);
        self::assertStringStartsWith("\u{FEFF}", $csv);
        self::assertStringContainsString('3800.00', $csv);
        [$file, $pdf] = $this->file($owner, '/units/' . $unit . '/statement/pdf');
        self::assertSame('application/pdf', $file->mime);
        self::assertStringStartsWith('%PDF-', $pdf);
    }

    public function testRentersAndOutsidersAreRefused(): void
    {
        [, $body] = $this->post($this->world->a->user('owner'), '/units', ['name' => 'شقة', 'type' => 'apartment']);
        $path = '/units/' . $body['data']['id'] . '/statement';
        foreach (['', '/csv', '/pdf'] as $tail) {
            self::assertSame(403, $this->call($this->world->a->user('renter'), $path . $tail)[0], $tail);
            self::assertSame(401, $this->call(null, $path . $tail)[0], $tail);
        }
    }

    private function expense(string $unit, int $amount, ?string $deletedAt): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_expenses', [
            'public_id' => strtoupper(substr(bin2hex(random_bytes(13)), 0, 26)), 'account_id' => $this->world->a->id,
            'unit_id' => (int) $this->db->get_var($this->db->prepare(
                'SELECT id FROM %i WHERE public_id = %s',
                $this->db->prefix . 'rm_units',
                $unit
            )),
            'spent_on' => $this->today->format('Y-m-d'), 'category' => 'maintenance', 'amount' => $amount,
            'currency' => 'EGP', 'responsibility' => 'owner', 'deleted_at' => $deletedAt, 'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** @return list<string> */
    private function rentDueDates(string $contract): array
    {
        return array_map('strval', $this->db->get_col($this->db->prepare(
            'SELECT c.due_date FROM %i c JOIN %i k ON k.id = c.contract_id WHERE k.public_id = %s AND c.type = %s',
            $this->db->prefix . 'rm_charges',
            $this->db->prefix . 'rm_contracts',
            $contract,
            'rent'
        )));
    }

    /** @return array{0: string, 1: string} the unit's and the contract's public ids */
    private function contract(string $renter, string $unit, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->post($owner, '/units', ['name' => $unit, 'type' => 'apartment']);
        $unitId = $body['data']['id'];
        [$status, $body] = $this->post($owner, '/contracts', [
            'unit_id' => $unitId, 'renter_id' => $renter, 'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'), 'rent' => ['amount' => 500000, 'currency' => 'EGP'],
            'frequency' => 1, 'grace_days' => 0, 'deposit' => ['amount' => 1000000, 'currency' => 'EGP'],
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $id = $body['data']['id'];
        [$status, $body] = $this->post($owner, '/contracts/' . $id . '/activate', [], 'activate-' . $id);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        return [$unitId, $id];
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
