<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Modules\Identity\Domain\RolePermissions;
use RentalManager\Modules\Identity\Domain\Scope;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\FixtureSchema;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

/** The accountant role (PLAN T12.3): reads the money side of an account and changes nothing. */
final class AccountantTest extends DatabaseTestCase
{
    private World $world;
    private int $accountant;
    private int $membership;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
        $this->world = new World($this->db);
        $member = $this->world->member($this->world->a, 'accountant');
        $this->accountant = $member['user'];
        $this->membership = $member['membership'];
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testEveryWriteAndEveryRouteOutsideTheRoleAnswers403(): void
    {
        $checked = 0;
        $writes = 0;
        foreach (Kernel::boot()->routes() as $id => $route) {
            if ($route->permission === null || !in_array($route->permission, RolePermissions::permissions(), true)) {
                continue;
            }
            $granted = RolePermissions::scope('accountant', $route->permission) !== Scope::None;
            if ($route->method !== 'GET') {
                self::assertFalse($granted, $id . ' is a write the accountant holds.');
                ++$writes;
            }
            if ($granted) {
                continue;
            }
            $path = preg_replace('/\(\?P<[A-Za-z_]+>[^)]*\)/', '01AAAAAAAAAAAAAAAAAAAAAAAA', $route->path);
            [$status, $body] = $this->call($this->accountant, $route->method, (string) $path, [], $route->idempotent);
            self::assertSame(403, $status, $id);
            self::assertSame('permission_denied', $body['error']['code'] ?? null, $id);
            ++$checked;
        }
        self::assertGreaterThan(40, $writes);
        self::assertGreaterThan($writes, $checked);
    }

    public function testMeShowsTheRoleAndItsReadOnlyPermissions(): void
    {
        [$status, $body] = $this->call($this->accountant, 'GET', '/me');
        self::assertSame(200, $status);
        self::assertSame('accountant', $body['data']['current']['role']);
        $permissions = $body['data']['current']['permissions'];
        sort($permissions);
        self::assertSame([
            'charges.view', 'contracts.view', 'deposits.view', 'documents.view', 'expenses.view', 'payments.view',
            'receipts.view', 'renters.view', 'reports.view', 'units.view',
        ], $permissions);
    }

    public function testTheAccountantReadsMoneyButNotIdNumbersOrOtherFiles(): void
    {
        foreach (['/units', '/renters', '/contracts', '/receipts', '/deposits', '/expenses', '/dashboard'] as $path) {
            [$status] = $this->call($this->accountant, 'GET', $path);
            self::assertSame(200, $status, $path);
        }
        foreach (['/maintenance', '/activity', '/members', '/settings'] as $path) {
            [$status] = $this->call($this->accountant, 'GET', $path);
            self::assertSame(403, $status, $path);
        }
        $renter = (string) $this->db->get_var($this->db->prepare(
            'SELECT public_id FROM %i WHERE id = %d',
            FixtureSchema::table($this->db, 'renters'),
            $this->world->a->renterId
        ));
        [$status] = $this->call($this->accountant, 'POST', '/renters/' . $renter . '/reveal-id');
        self::assertSame(403, $status);
    }

    public function testTheAccountantOpensPaymentProofsAndExpenseInvoicesOnly(): void
    {
        $proof = $this->document('payment_proof');
        $invoice = $this->document('expense_invoice');
        $id = $this->document('renter_id');
        $contract = $this->document('contract');

        [$status, $body] = $this->call($this->accountant, 'GET', '/documents');
        self::assertSame(200, $status);
        $listed = array_column($body['data'], 'id');
        sort($listed);
        $expected = [$proof, $invoice];
        sort($expected);
        self::assertSame($expected, $listed);
        self::assertSame(2, $body['meta']['total'] ?? count($listed));

        foreach ([$proof, $invoice] as $document) {
            [$status] = $this->call($this->accountant, 'GET', '/documents/' . $document);
            self::assertSame(200, $status);
        }
        foreach ([$id, $contract] as $document) {
            [$status] = $this->call($this->accountant, 'GET', '/documents/' . $document);
            self::assertSame(404, $status);
            [$status] = $this->call($this->accountant, 'GET', '/documents/' . $document . '/download');
            self::assertSame(404, $status);
        }
        [$status, $body] = $this->call($this->world->a->user('owner'), 'GET', '/documents');
        self::assertSame(200, $status);
        self::assertCount(4, $body['data']);
    }

    public function testOwnersInviteAccountantsAndMoveMembersToAndFromTheRole(): void
    {
        $owner = $this->world->a->user('owner');
        [$status, $body] = $this->call($owner, 'POST', '/invitations', [
            'role' => 'accountant', 'email' => 'books@example.test', 'mobile' => '',
        ]);
        self::assertSame(201, $status);
        self::assertSame('accountant', $body['data']['role']);

        [$status] = $this->call($this->world->a->user('manager'), 'POST', '/invitations', [
            'role' => 'accountant', 'email' => 'other@example.test', 'mobile' => '',
        ]);
        self::assertSame(403, $status);
        [$status] = $this->call($this->accountant, 'POST', '/invitations', [
            'role' => 'accountant', 'email' => 'third@example.test', 'mobile' => '',
        ]);
        self::assertSame(403, $status);

        $manager = $this->membershipId($this->world->a->memberships['manager']);
        [$status] = $this->call($owner, 'PATCH', '/members/' . $manager, ['role' => 'accountant']);
        self::assertSame(204, $status);
        self::assertSame('accountant', $this->role($this->world->a->memberships['manager']));
        $moved = $this->membershipId($this->membership);
        [$status] = $this->call($owner, 'PATCH', '/members/' . $moved, ['role' => 'manager']);
        self::assertSame(204, $status);
        self::assertSame('manager', $this->role($this->membership));

        [, $body] = $this->call($owner, 'GET', '/members');
        self::assertContains('accountant', array_column($body['data'], 'role'));
    }

    private function membershipId(int $id): string
    {
        return (string) $this->db->get_var($this->db->prepare(
            'SELECT public_id FROM %i WHERE id = %d',
            $this->db->prefix . 'rm_memberships',
            $id
        ));
    }

    private function role(int $id): string
    {
        return (string) $this->db->get_var($this->db->prepare(
            'SELECT role FROM %i WHERE id = %d',
            $this->db->prefix . 'rm_memberships',
            $id
        ));
    }

    private function document(string $type): string
    {
        $publicId = '01DAC' . strtoupper(bin2hex(random_bytes(10))) . 'A';
        $now = gmdate('Y-m-d H:i:s');
        $inserted = $this->db->insert($this->db->prefix . 'rm_documents', [
            'public_id' => $publicId, 'account_id' => $this->world->a->id, 'type' => $type,
            'sensitivity' => 'normal', 'status' => 'attached', 'storage_key' => 'missing/' . $publicId,
            'mime' => 'application/pdf', 'size_bytes' => 10, 'name' => $type, 'checksum' => str_repeat('0', 64),
            'owner_type' => null, 'owner_id' => null, 'renter_id' => null, 'internal' => 0,
            'created_at' => $now, 'attached_at' => $now, 'updated_at' => $now,
        ]);
        self::assertNotFalse($inserted, $this->db->last_error);
        return $publicId;
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array{int, array<string, mixed>}
     */
    private function call(int $user, string $method, string $path, ?array $body = null, bool $idempotent = false): array
    {
        wp_set_current_user($user);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        if ($idempotent) {
            $request->set_header('Idempotency-Key', 'accountant-' . bin2hex(random_bytes(8)));
        }
        if ($body !== null && $method !== 'GET') {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode((object) $body));
        }
        $response = rest_do_request($request);
        wp_set_current_user(0);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }
}
