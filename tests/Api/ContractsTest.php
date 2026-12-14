<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

final class ContractsTest extends DatabaseTestCase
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
        // A real renter of account A, linked to A's renter login.
        $this->renter = strtoupper(substr(bin2hex(random_bytes(13)), 0, 26));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_renters', [
            'account_id' => $this->world->a->id, 'public_id' => $this->renter, 'party_type' => 'individual',
            'full_name' => 'منى', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->db->update(
            $this->db->prefix . 'rm_memberships',
            ['renter_id' => (int) $this->db->insert_id],
            ['id' => $this->world->a->memberships['renter']]
        );
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testStaffDraftPreviewAndActivateAContract(): void
    {
        $owner = $this->world->a->user('owner');
        $terms = $this->terms();

        [$status, $body] = $this->call($owner, 'POST', '/contracts/preview', $terms);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertCount(13, $body['data'], 'A deposit and twelve months of rent.');
        self::assertSame(['type' => 'deposit', 'amount' => ['amount' => 1000000, 'currency' => 'EGP']], [
            'type' => $body['data'][0]['type'], 'amount' => $body['data'][0]['amount'],
        ]);
        self::assertSame(0, $this->rows('contracts'), 'The preview stores nothing.');

        [$status, $body] = $this->call($owner, 'POST', '/contracts', $terms);
        self::assertSame(201, $status);
        $contract = $body['data'];
        self::assertSame(['draft', 'draft'], [$contract['status'], $contract['state']]);
        self::assertSame(['amount' => 500000, 'currency' => 'EGP'], $contract['rent']);
        self::assertSame('شقة 1', $contract['unit']['name']);
        self::assertSame([], $contract['charges']);
        $id = $contract['id'];

        [$status, $body] = $this->call($owner, 'PATCH', '/contracts/' . $id, [
            'rent' => ['amount' => 550000, 'currency' => 'EGP'],
        ]);
        self::assertSame(200, $status);
        self::assertSame(550000, $body['data']['rent']['amount']);

        [$status, $body] = $this->call($owner, 'GET', '/contracts/' . $id . '/schedule');
        self::assertSame(200, $status);
        self::assertSame(550000, $body['data'][1]['amount']['amount']);

        [$status, $body] = $this->call($owner, 'PUT', '/contracts/' . $id . '/opening-balance', [
            'arrears' => [[
                'description' => 'متأخرات قديمة', 'due_date' => '2025-12-01',
                'amount' => ['amount' => 200000, 'currency' => 'EGP'],
            ]],
            'deposit_held' => ['amount' => 1000000, 'currency' => 'EGP'],
            'credit' => null,
        ]);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame(['amount' => 1000000, 'currency' => 'EGP'], $body['data']['deposit_held']);

        [$status] = $this->call($owner, 'POST', '/contracts/' . $id . '/activate', []);
        self::assertSame(400, $status, 'Activation needs an Idempotency-Key.');
        $activate = '/contracts/' . $id . '/activate';
        [$status, $body] = $this->call($owner, 'POST', $activate, [], [], 'a', 'contract-key-1');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame('active', $body['data']['status']);
        self::assertCount(14, $body['data']['charges'], 'Deposit, twelve rents and the arrear.');
        [$status] = $this->call($owner, 'POST', '/contracts/' . $id . '/activate', [], [], 'a', 'contract-key-1');
        self::assertSame(200, $status, 'The same key replays the first answer.');

        [$status, $body] = $this->call($owner, 'GET', '/contracts', [], ['status' => 'active']);
        self::assertSame(200, $status);
        self::assertSame([$id], array_column($body['data'], 'id'));
        self::assertSame(1, $body['meta']['total']);

        [$status, $body] = $this->call($owner, 'POST', '/contracts/' . $id . '/amendments', [
            'effective_date' => '2027-06-01', 'rent' => ['amount' => 600000, 'currency' => 'EGP'],
        ], [], 'a', 'contract-key-2');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        self::assertSame('2027-06-01', $body['data']['amendments'][0]['effective_date']);

        [$status, $body] = $this->call($owner, 'POST', '/contracts/' . $id . '/terminate', [
            'termination_date' => '2027-09-30',
        ], [], 'a', 'contract-key-3');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame(['terminated', '2027-09-30'], [$body['data']['status'], $body['data']['termination_date']]);
    }

    public function testMoneyMustBeAnObjectInTheAccountCurrency(): void
    {
        $owner = $this->world->a->user('owner');
        [$status, $body] = $this->call($owner, 'POST', '/contracts', [
            'rent' => ['amount' => 500000, 'currency' => 'USD'], 'deposit' => 1000,
        ] + $this->terms());
        self::assertSame(400, $status);
        self::assertSame(['deposit' => 'invalid', 'rent' => 'currency_mismatch'], $body['error']['details']['fields']);

        $unknown = ['rent' => null, 'color' => 'red'] + $this->terms();
        [$status, $body] = $this->call($owner, 'POST', '/contracts', $unknown);
        self::assertSame(400, $status);
        self::assertSame(['color' => 'unknown'], $body['error']['details']['fields']);

        [$status, $body] = $this->call($owner, 'POST', '/contracts', ['rent' => null] + $this->terms());
        self::assertSame(400, $status);
        self::assertSame('required', $body['error']['details']['fields']['rent']);
    }

    public function testRentersSeeOnlyTheirOwnContractsAndNoDrafts(): void
    {
        $owner = $this->world->a->user('owner');
        $renter = $this->world->a->user('renter');
        [, $body] = $this->call($owner, 'POST', '/contracts', $this->terms());
        $draft = $body['data']['id'];

        [$status, $body] = $this->call($renter, 'GET', '/contracts');
        self::assertSame([200, []], [$status, $body['data']]);
        [$status] = $this->call($renter, 'GET', '/contracts/' . $draft);
        self::assertSame(404, $status);
        $id = '/contracts/' . $draft;
        $denied = [
            ['POST', '/contracts'], ['POST', '/contracts/preview'], ['PATCH', $id], ['GET', $id . '/schedule'],
            ['PUT', $id . '/opening-balance'], ['POST', $id . '/activate'], ['POST', $id . '/terminate'],
            ['POST', $id . '/amendments'], ['POST', $id . '/renew'], ['POST', $id . '/close'],
            ['POST', $id . '/discard'],
        ];
        foreach ($denied as [$method, $path]) {
            [$status] = $this->call($renter, $method, $path, $method === 'GET' ? null : [], [], 'a', 'denied-key-1');
            self::assertSame(403, $status, $method . ' ' . $path);
        }

        $this->call($owner, 'POST', '/contracts/' . $draft . '/activate', [], [], 'a', 'contract-key-r');
        [$status, $body] = $this->call($renter, 'GET', '/contracts');
        self::assertSame([$draft], array_column($body['data'], 'id'));
        [$status, $body] = $this->call($renter, 'GET', '/contracts/' . $draft);
        self::assertSame(200, $status);
        self::assertNull($body['data']['opening_balance']);
        self::assertCount(13, $body['data']['charges']);
        [$status, $body] = $this->call($renter, 'GET', '/contracts', [], ['status' => 'draft']);
        self::assertSame([], $body['data']);
    }

    /** @return array<string, mixed> */
    private function terms(): array
    {
        static $unit = null;
        [, $body] = $this->call($this->world->a->user('owner'), 'POST', '/units', [
            'name' => 'شقة ' . (++$unit), 'type' => 'apartment',
        ]);
        return [
            'unit_id' => $body['data']['id'], 'renter_id' => $this->renter, 'start_date' => '2027-01-01',
            'end_date' => '2027-12-31', 'rent' => ['amount' => 500000, 'currency' => 'EGP'], 'frequency' => 1,
            'deposit' => ['amount' => 1000000, 'currency' => 'EGP'],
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
        string $account = 'a',
        ?string $key = null
    ): array {
        wp_set_current_user($user ?? 0);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $account === 'a' ? $this->world->a->publicId : $this->world->b->publicId);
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
