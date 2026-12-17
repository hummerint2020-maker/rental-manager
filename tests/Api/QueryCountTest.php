<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

/** T11.2: list endpoints read a fixed number of times, however many rows they show (no N+1). */
final class QueryCountTest extends DatabaseTestCase
{
    private World $world;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        $this->world = new World($this->db);
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testUnitListDoesNotReadOncePerUnit(): void
    {
        $owner = $this->world->a->user('owner');
        $this->units($owner, 2);
        $few = $this->statements($owner, '/units');
        $this->units($owner, 10);
        $many = $this->statements($owner, '/units');
        self::assertSame($few, $many, 'GET /units must not run a query per unit.');
    }

    public function testMeDoesNotReadOncePerMembership(): void
    {
        $owner = $this->world->a->user('owner');
        $one = $this->statements($owner, '/me');
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_memberships', [
            'account_id' => $this->world->b->id, 'public_id' => '0MEMBERSHIPB0000000000000Q', 'user_id' => $owner,
            'role' => 'manager', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $two = $this->statements($owner, '/me');
        self::assertSame($one, $two, 'GET /me must not read one account per membership.');
    }

    private function units(int $owner, int $count): void
    {
        static $n = 0;
        for ($i = 0; $i < $count; $i++) {
            wp_set_current_user($owner);
            $request = new WP_REST_Request('POST', '/' . Route::NAMESPACE . '/units');
            $request->set_header('X-RM-Account', $this->world->a->publicId);
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode(['name' => 'Unit ' . ++$n, 'type' => 'apartment']));
            self::assertSame(201, rest_do_request($request)->get_status());
        }
    }

    private function statements(int $user, string $path): int
    {
        wp_set_current_user($user);
        $request = new WP_REST_Request('GET', '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        rest_do_request($request); // warm per-request caches that do not depend on the rows
        $before = $this->questions();
        $response = rest_do_request($request);
        $after = $this->questions();
        self::assertSame(200, $response->get_status(), (string) wp_json_encode($response->get_data()));
        return $after - $before;
    }

    private function questions(): int
    {
        $row = $this->db->get_row("SHOW SESSION STATUS LIKE 'Questions'", ARRAY_N);
        return (int) ($row[1] ?? 0);
    }
}
