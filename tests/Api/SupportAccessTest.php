<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\SupportRequests;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;
use WP_UnitTest_Factory;

/** DOMAIN §17 support access through the real router (PLAN T9.4). */
final class SupportAccessTest extends DatabaseTestCase
{
    private World $world;
    private int $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        $this->world = new World($this->db);
        $admin = (new WP_UnitTest_Factory())->user->create(['role' => 'administrator']);
        self::assertIsInt($admin);
        $this->admin = $admin;
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testTheOwnerApprovesAReadOnlyGrantThatNeverWrites(): void
    {
        $grant = $this->request('read_only', 24, 'Ticket 512: receipts look wrong');
        self::assertSame(404, $this->call($this->admin, 'GET', '/units')[0], 'A pending request opens nothing.');

        [$status, $body] = $this->call($this->world->a->user('owner'), 'GET', '/support-grants');
        self::assertSame(200, $status);
        self::assertSame(
            [$grant, 'read_only', 24, 'Ticket 512: receipts look wrong', 'pending'],
            [$body['data'][0]['id'], $body['data'][0]['scope'], $body['data'][0]['hours'], $body['data'][0]['reason'],
                $body['data'][0]['state']]
        );
        [$status, $body] = $this->call($this->world->a->user('manager'), 'GET', '/support-grants');
        self::assertSame([403, 'permission_denied'], [$status, $body['error']['code']]);
        self::assertSame(403, $this->call($this->world->a->user('manager'), 'POST', $this->path($grant, 'approve'))[0]);

        self::assertSame(204, $this->call($this->world->a->user('owner'), 'POST', $this->path($grant, 'approve'))[0]);
        [$status, $body] = $this->call($this->world->a->user('owner'), 'POST', $this->path($grant, 'approve'));
        self::assertSame([409, 'support_grant_closed'], [$status, $body['error']['code']]);

        self::assertSame(200, $this->call($this->admin, 'GET', '/units')[0]);
        [$status, $body] = $this->call($this->admin, 'GET', '/me', null, '');
        self::assertSame(200, $status);
        self::assertNull($body['data']['current'], 'The admin picks the account; a support grant needs the header.');
        [, $body] = $this->call($this->admin, 'GET', '/me');
        self::assertSame('support', $body['data']['memberships'][0]['role']);
        self::assertSame('read_only', $body['data']['current']['support']['scope']);
        self::assertNotNull($body['data']['current']['support']['expires_at']);
        self::assertNotContains('account.support.approve', $body['data']['current']['permissions']);

        foreach (
            [
            ['POST', '/units', ['name' => 'support', 'type' => 'shop']],
            ['POST', '/renters/01NOTAREALRENTER0000000000/reveal-id', null],
            ['GET', '/documents/' . $this->sensitiveDocument() . '/download', null],
            ] as [$method, $path, $data]
        ) {
            [$status, $body] = $this->call($this->admin, $method, $path, $data);
            self::assertSame([403, 'support_read_only'], [$status, $body['error']['code']], $method . ' ' . $path);
        }
        self::assertSame(404, $this->call($this->admin, 'GET', '/units', null, $this->world->b->publicId)[0]);
    }

    public function testAReadWriteGrantActsOnBehalfOfTheAccountAndIsAudited(): void
    {
        $grant = $this->request('read_write', 2, 'Fix a unit name');
        $this->call($this->world->a->user('owner'), 'POST', $this->path($grant, 'approve'));

        [$status] = $this->call($this->admin, 'POST', '/units', ['name' => 'by support', 'type' => 'shop']);
        self::assertSame(201, $status);
        $row = $this->db->get_row($this->db->prepare(
            'SELECT actor_type, actor_user_id, on_behalf_of_account FROM %i WHERE account_id = %d AND action = %s',
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id,
            'unit.created'
        ), ARRAY_A);
        self::assertSame(
            ['actor_type' => 'support', 'actor_user_id' => (string) $this->admin,
                'on_behalf_of_account' => (string) $this->world->a->id],
            $row
        );
        // Support works with manager permissions: no users, settings, export or support answers.
        self::assertSame(403, $this->call($this->admin, 'GET', '/members')[0]);
        self::assertSame(403, $this->call($this->admin, 'GET', '/support-grants')[0]);
    }

    public function testRevokedAndExpiredGrantsAreDenied(): void
    {
        $grant = $this->request('read_write', 24, 'Look at a charge');
        $owner = $this->world->a->user('owner');
        $this->call($owner, 'POST', $this->path($grant, 'approve'));
        self::assertSame(200, $this->call($this->admin, 'GET', '/units')[0]);

        $this->db->update($this->db->prefix . 'rm_support_grants', [
            'expires_at' => gmdate('Y-m-d H:i:s', time() - 60),
        ], ['public_id' => $grant]);
        self::assertSame(404, $this->call($this->admin, 'GET', '/units')[0]);
        [, $body] = $this->call($owner, 'GET', '/support-grants');
        self::assertSame('expired', $body['data'][0]['state']);
        self::assertSame(409, $this->call($owner, 'POST', $this->path($grant, 'revoke'))[0]);

        $second = $this->request('read_only', 24, 'Again');
        $this->call($owner, 'POST', $this->path($second, 'approve'));
        self::assertSame(200, $this->call($this->admin, 'GET', '/units')[0]);
        self::assertSame(204, $this->call($owner, 'POST', $this->path($second, 'revoke'))[0]);
        self::assertSame(404, $this->call($this->admin, 'GET', '/units')[0]);

        $this->db->insert($this->db->prefix . 'rm_support_grants', [
            'account_id' => $this->world->a->id, 'public_id' => '01ABCDEFGHJKMNPQRSTVWXYZ00',
            'admin_user_id' => $this->admin,
            'scope' => 'read_only', 'hours' => 24, 'reason' => 'old', 'status' => 'pending',
            'created_at' => gmdate('Y-m-d H:i:s', time() - 73 * 3600), 'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        [$status, $body] = $this->call($owner, 'POST', $this->path('01ABCDEFGHJKMNPQRSTVWXYZ00', 'approve'));
        self::assertSame([409, 'support_grant_closed'], [$status, $body['error']['code']]);
    }

    public function testAReadOnlyAccountCanStillAnswerSupport(): void
    {
        $this->db->update($this->db->prefix . 'rm_subscriptions', [
            'status' => 'expired', 'trial_ends_at' => null, 'current_period_end' => null,
        ], ['account_id' => $this->world->a->id]);
        $grant = $this->request('read_only', 4, 'Help with renewal');
        $owner = $this->world->a->user('owner');
        self::assertSame(409, $this->call($owner, 'POST', '/units', ['name' => 'x', 'type' => 'shop'])[0]);
        self::assertSame(204, $this->call($owner, 'POST', $this->path($grant, 'reject'))[0]);
        [, $body] = $this->call($owner, 'GET', '/support-grants');
        self::assertSame('rejected', $body['data'][0]['state']);
        self::assertSame(404, $this->call($this->admin, 'GET', '/units')[0]);
    }

    public function testRequestsAreCheckedAndAudited(): void
    {
        $support = $this->support();
        foreach (
            [['admin', 24, 'x', 'scope'], ['read_only', 73, 'x', 'hours'], ['read_only', 0, 'x', 'hours'],
            ['read_only', 24, ' ', 'reason']] as [$scope, $hours, $reason, $field]
        ) {
            try {
                $support->request($scope, $hours, $reason);
                self::fail('Expected a validation failure for ' . $field);
            } catch (\RentalManager\Kernel\Errors\ValidationFailed $error) {
                self::assertSame([$field], array_keys($error->details()['fields']));
            }
        }
        $support->request('read_only', 72, 'Ticket 9');
        $row = $this->db->get_row($this->db->prepare(
            'SELECT actor_type, actor_user_id, meta_json FROM %i WHERE account_id = %d AND action = %s',
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id,
            'support.requested'
        ), ARRAY_A);
        self::assertSame(['system_admin', (string) $this->admin], [$row['actor_type'], $row['actor_user_id']]);
        self::assertSame('Ticket 9', json_decode((string) $row['meta_json'], true)['reason']);
    }

    private function request(string $scope, int $hours, string $reason): string
    {
        return $this->support()->request($scope, $hours, $reason);
    }

    private function support(): SupportRequests
    {
        wp_set_current_user($this->admin);
        $root = (new ReflectionProperty(Kernel::class, 'container'))->getValue(Kernel::boot());
        self::assertInstanceOf(Container::class, $root);
        $context = new AccountContext($this->world->a->id, $this->admin, null, 'system_admin', 'system_admin');
        $scope = $root->scope($context);
        $support = $scope->get(SupportRequests::class);
        self::assertInstanceOf(SupportRequests::class, $support);
        return $support;
    }

    private function sensitiveDocument(): string
    {
        $publicId = '01SENS' . strtoupper(bin2hex(random_bytes(10)));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_documents', [
            'public_id' => $publicId, 'account_id' => $this->world->a->id, 'type' => 'renter_id',
            'sensitivity' => 'sensitive', 'status' => 'attached',
            'storage_key' => $this->world->a->publicId . '/' . bin2hex(random_bytes(16)), 'mime' => 'application/pdf',
            'size_bytes' => 10, 'name' => 'A id', 'checksum' => str_repeat('0', 64), 'owner_type' => 'renter',
            'owner_id' => $this->world->a->renterId, 'renter_id' => $this->world->a->renterId, 'internal' => 0,
            'created_at' => $now, 'attached_at' => $now, 'updated_at' => $now,
        ]);
        return $publicId;
    }

    private function path(string $grant, string $action): string
    {
        return '/support-grants/' . $grant . '/' . $action;
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(
        int $user,
        string $method,
        string $path,
        ?array $body = null,
        ?string $account = null
    ): array {
        wp_set_current_user($user);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        if ($account !== '') {
            $request->set_header('X-RM-Account', $account ?? $this->world->a->publicId);
        }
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
