<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Modules\Units\Domain\UnitLimit;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

final class UnitsTest extends DatabaseTestCase
{
    private World $world;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
        $this->world = new World($this->db);
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testStaffCreateReadAndEditUnitsWithAudit(): void
    {
        $manager = $this->world->a->user('manager');
        [$status, $body] = $this->call($manager, 'POST', '/units', [
            'name' => 'شقة 12', 'type' => 'apartment', 'address' => 'المعادي', 'notes' => 'دور ثالث',
        ]);
        self::assertSame(201, $status);
        $unit = $body['data'];
        self::assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/D', $unit['id']);
        self::assertSame(
            ['id', 'name', 'type', 'status', 'availability_flag', 'address', 'notes', 'archived_at', 'created_at',
                'updated_at'],
            array_keys($unit)
        );
        self::assertSame(['شقة 12', 'apartment', 'available', 'available', 'المعادي', 'دور ثالث', null], [
            $unit['name'], $unit['type'], $unit['status'], $unit['availability_flag'], $unit['address'],
            $unit['notes'], $unit['archived_at'],
        ]);

        [$status, $body] = $this->call($this->world->a->user('owner'), 'GET', '/units/' . $unit['id']);
        self::assertSame(200, $status);
        self::assertSame($unit['id'], $body['data']['id']);

        [$status, $body] = $this->call($manager, 'PATCH', '/units/' . $unit['id'], [
            'availability_flag' => 'maintenance', 'notes' => null,
        ]);
        self::assertSame(200, $status);
        self::assertSame(['maintenance', 'maintenance', null, 'شقة 12'], [
            $body['data']['status'], $body['data']['availability_flag'], $body['data']['notes'], $body['data']['name'],
        ]);
        // The same values again change nothing.
        [$status] = $this->call($manager, 'PATCH', '/units/' . $unit['id'], ['availability_flag' => 'maintenance']);
        self::assertSame(200, $status);

        $created = $this->audit('unit.created');
        self::assertCount(1, $created);
        self::assertSame(['after' => 'شقة 12'], $created[0]['name']);
        self::assertSame([[
            'availability_flag' => ['before' => 'available', 'after' => 'maintenance'],
            'notes' => ['before' => 'دور ثالث', 'after' => null],
        ]], $this->audit('unit.updated'));
    }

    public function testValidationReportsEachField(): void
    {
        $owner = $this->world->a->user('owner');
        [$status, $body] = $this->call($owner, 'POST', '/units', [
            'name' => '', 'type' => 'castle', 'availability_flag' => 'rented',
        ]);
        self::assertSame(400, $status);
        self::assertSame(
            ['availability_flag' => 'not_allowed', 'name' => 'required', 'type' => 'not_allowed'],
            $body['error']['details']['fields']
        );
        [$status] = $this->call($owner, 'POST', '/units', ['name' => 'x', 'type' => 'villa', 'archived_at' => 'now']);
        self::assertSame(400, $status);
        $id = $this->create('فيلا');
        [$status, $body] = $this->call($owner, 'PATCH', '/units/' . $id, ['name' => str_repeat('a', 191)]);
        self::assertSame(400, $status);
        self::assertSame(['name' => 'too_long'], $body['error']['details']['fields']);
        self::assertSame(0, $this->countRows('unit.updated'));
    }

    public function testFiltersPagingAndArchive(): void
    {
        $owner = $this->world->a->user('owner');
        $shop = $this->create('محل 1', 'shop');
        $this->create('شقة 1');
        $this->create('شقة 2', 'apartment', 'inactive');

        $names = fn (array $query): array => array_column(
            $this->call($owner, 'GET', '/units', null, $query)[1]['data'],
            'name'
        );
        self::assertSame(['شقة 1', 'شقة 2', 'محل 1'], $names([]));
        self::assertSame(['محل 1'], $names(['type' => 'shop']));
        self::assertSame(['شقة 2'], $names(['status' => 'inactive']));
        self::assertSame([], $names(['status' => 'rented']));
        self::assertSame(['شقة 1', 'شقة 2'], $names(['q' => 'شقة']));
        self::assertSame([], $names(['q' => '%']));
        [, $body] = $this->call($owner, 'GET', '/units', null, ['per_page' => '2', 'page' => '2']);
        self::assertSame(['محل 1'], array_column($body['data'], 'name'));
        self::assertSame(['page' => 2, 'per_page' => 2, 'total' => 3], $body['meta']);
        [$status, $body] = $this->call($owner, 'GET', '/units', null, ['status' => 'gone', 'sort' => 'x']);
        self::assertSame(400, $status);

        [$status, $body] = $this->call($owner, 'POST', '/units/' . $shop . '/archive');
        self::assertSame(200, $status);
        self::assertNotNull($body['data']['archived_at']);
        self::assertSame(['شقة 1', 'شقة 2'], $names([]));
        self::assertSame(['محل 1'], $names(['archived' => '1']));
        [$status] = $this->call($owner, 'POST', '/units/' . $shop . '/archive');
        self::assertSame(200, $status);
        [$status, $body] = $this->call($owner, 'POST', '/units/' . $shop . '/restore');
        self::assertSame(200, $status);
        self::assertNull($body['data']['archived_at']);
        self::assertSame(1, $this->countRows('unit.archived'));
        self::assertSame(1, $this->countRows('unit.restored'));

        // Account B sees none of A's units.
        [, $body] = $this->call($this->world->b->user('owner'), 'GET', '/units', null, [], 'b');
        self::assertSame([], $body['data']);
    }

    public function testRentersManageNothingAndSeeOnlyTheirOwnUnits(): void
    {
        $id = $this->create('شقة 7');
        $renter = $this->world->a->user('renter');
        [$status, $body] = $this->call($renter, 'GET', '/units');
        self::assertSame(200, $status);
        self::assertSame([], $body['data'], 'No contracts yet, so the renter has no units.');
        [$status] = $this->call($renter, 'GET', '/units/' . $id);
        self::assertSame(404, $status);
        foreach (
            [['POST', '/units', ['name' => 'x', 'type' => 'villa']], ['PATCH', '/units/' . $id, ['name' => 'x']],
            ['POST', '/units/' . $id . '/archive', null], ['POST', '/units/' . $id . '/restore', null]] as [$m, $p, $b]
        ) {
            [$status] = $this->call($renter, $m, $p, $b);
            self::assertSame(403, $status, $m . ' ' . $p);
        }
        [$status] = $this->call(null, 'GET', '/units');
        self::assertSame(401, $status);
    }

    public function testUnitLimitCountsActiveUnitsOnly(): void
    {
        $owner = $this->world->a->user('owner');
        $first = $this->create('أولى');
        // Fill the account up to the limit with direct rows; the API must refuse the next one.
        $now = gmdate('Y-m-d H:i:s');
        for ($i = 1; $i < UnitLimit::MAX; $i++) {
            $this->db->insert($this->db->prefix . 'rm_units', [
                'public_id' => sprintf('01AAAA%020d', $i), 'account_id' => $this->world->a->id, 'name' => 'u' . $i,
                'type' => 'apartment', 'availability_flag' => 'available', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        [$status, $body] = $this->call($owner, 'POST', '/units', ['name' => 'زيادة', 'type' => 'villa']);
        self::assertSame(422, $status);
        self::assertSame('limit_reached', $body['error']['code']);
        self::assertSame(['key' => 'units.max', 'limit' => UnitLimit::MAX], $body['error']['details']);

        [$status] = $this->call($owner, 'POST', '/units/' . $first . '/archive');
        self::assertSame(200, $status);
        [$status, $body] = $this->call($owner, 'POST', '/units', ['name' => 'زيادة', 'type' => 'villa']);
        self::assertSame(201, $status);
        [$status, $body] = $this->call($owner, 'POST', '/units/' . $first . '/restore');
        self::assertSame(422, $status);
        self::assertSame('limit_reached', $body['error']['code']);
        // Account B is not affected by A's count.
        $bOwner = $this->world->b->user('owner');
        [$status] = $this->call($bOwner, 'POST', '/units', ['name' => 'b', 'type' => 'villa'], [], 'b');
        self::assertSame(201, $status);
    }

    private function create(string $name, string $type = 'apartment', string $flag = 'available'): string
    {
        [$status, $body] = $this->call($this->world->a->user('owner'), 'POST', '/units', [
            'name' => $name, 'type' => $type, 'availability_flag' => $flag,
        ]);
        self::assertSame(201, $status);
        return (string) $body['data']['id'];
    }

    private function countRows(string $action): int
    {
        return count($this->audit($action));
    }

    /** @return list<mixed> each entry's decoded diff */
    private function audit(string $action): array
    {
        $rows = $this->db->get_col($this->db->prepare(
            'SELECT diff_json FROM %i WHERE account_id = %d AND action = %s ORDER BY id',
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id,
            $action
        ));
        return array_map(static fn (string $json): mixed => json_decode($json, true), $rows);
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
        string $account = 'a'
    ): array {
        wp_set_current_user($user ?? 0);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $account === 'a' ? $this->world->a->publicId : $this->world->b->publicId);
        $request->set_query_params($query);
        if ($body !== null) {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode($body));
        }
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }
}
