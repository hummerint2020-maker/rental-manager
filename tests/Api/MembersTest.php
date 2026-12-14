<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

final class MembersTest extends DatabaseTestCase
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

    public function testOwnerListsActiveMembersWithContactsAndMarksThemself(): void
    {
        $owner = $this->world->a->user('owner');
        $this->db->insert($this->db->prefix . 'rm_login_identifiers', [
            'user_id' => $this->world->a->user('manager'), 'type' => 'mobile', 'value' => '+201001234567',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        [$status, $body] = $this->call($owner, 'GET', '/members');
        self::assertSame(200, $status);
        $members = $body['data'];
        self::assertSame(['owner', 'manager', 'renter'], array_column($members, 'role'));
        self::assertSame(['id', 'role', 'display_name', 'email', 'mobile', 'is_me'], array_keys($members[0]));
        self::assertTrue($members[0]['is_me']);
        self::assertFalse($members[1]['is_me']);
        self::assertSame('+201001234567', $members[1]['mobile']);
        self::assertStringEndsWith('@example.test', (string) $members[1]['email']);
        self::assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/D', $members[0]['id']);
        self::assertStringNotContainsString((string) $this->world->b->user('owner'), (string) wp_json_encode(
            array_column($members, 'id')
        ));

        $this->removeMembership('renter');
        [, $body] = $this->call($owner, 'GET', '/members');
        self::assertSame(['owner', 'manager'], array_column($body['data'], 'role'));
    }

    public function testOnlyOwnersManageMembers(): void
    {
        foreach (['manager', 'renter'] as $role) {
            [$status, $body] = $this->call($this->world->a->user($role), 'GET', '/members');
            self::assertSame(403, $status, $role);
            [$status] = $this->call(
                $this->world->a->user($role),
                'PATCH',
                '/members/' . $this->publicId('owner'),
                ['role' => 'manager']
            );
            self::assertSame(403, $status, $role);
            [$status] = $this->call($this->world->a->user($role), 'DELETE', '/members/' . $this->publicId('owner'));
            self::assertSame(403, $status, $role);
        }
    }

    public function testOwnerPromotesAndDemotesWithAudit(): void
    {
        $owner = $this->world->a->user('owner');
        $manager = $this->publicId('manager');
        [$status] = $this->call($owner, 'PATCH', '/members/' . $manager, ['role' => 'owner']);
        self::assertSame(204, $status);
        self::assertSame('owner', $this->role('manager'));

        // Two owners now: the promoted one can be demoted again, and the same role is a no-op.
        [$status] = $this->call($owner, 'PATCH', '/members/' . $manager, ['role' => 'owner']);
        self::assertSame(204, $status);
        [$status] = $this->call($owner, 'PATCH', '/members/' . $manager, ['role' => 'manager']);
        self::assertSame(204, $status);
        self::assertSame('manager', $this->role('manager'));
        self::assertSame(
            [
                ['role' => ['before' => 'manager', 'after' => 'owner']],
                ['role' => ['before' => 'owner', 'after' => 'manager']],
            ],
            $this->audit('membership.role_changed')
        );
    }

    public function testRoleRulesFromDomain(): void
    {
        $owner = $this->world->a->user('owner');
        $change = fn (string $who, string $role): array => $this->call(
            $owner,
            'PATCH',
            '/members/' . $this->publicId($who),
            ['role' => $role]
        );
        [$status, $body] = $change('owner', 'manager');
        self::assertSame([422, 'own_role'], [$status, $body['error']['code']]);
        [$status, $body] = $change('renter', 'manager');
        self::assertSame([422, 'role_change_not_allowed'], [$status, $body['error']['code']]);
        [$status, $body] = $change('manager', 'renter');
        self::assertSame([400, 'validation_failed'], [$status, $body['error']['code']]);
        [$status] = $change('manager', 'admin');
        self::assertSame(400, $status);

        // With two owners, the promoted owner may demote the original one, who then loses the right to manage.
        $this->call($owner, 'PATCH', '/members/' . $this->publicId('manager'), ['role' => 'owner']);
        $second = $this->world->a->user('manager');
        [$status] = $this->call($second, 'PATCH', '/members/' . $this->publicId('owner'), ['role' => 'manager']);
        self::assertSame(204, $status);
        self::assertSame(['manager', 'owner'], [$this->role('owner'), $this->role('manager')]);
        [$status] = $this->call($owner, 'PATCH', '/members/' . $this->publicId('manager'), ['role' => 'manager']);
        self::assertSame(403, $status);
    }

    public function testRemoveRulesAndForeignOrUnknownIds(): void
    {
        $owner = $this->world->a->user('owner');
        [$status, $body] = $this->call($owner, 'DELETE', '/members/' . $this->publicId('owner'));
        self::assertSame([422, 'last_owner'], [$status, $body['error']['code']]);

        $this->call($owner, 'PATCH', '/members/' . $this->publicId('manager'), ['role' => 'owner']);
        [$status, $body] = $this->call($owner, 'DELETE', '/members/' . $this->publicId('owner'));
        self::assertSame([422, 'own_membership'], [$status, $body['error']['code']]);

        [$status] = $this->call($owner, 'DELETE', '/members/' . $this->publicId('manager', 'b'));
        self::assertSame(404, $status);
        [$status] = $this->call($owner, 'DELETE', '/members/0000000000000000000000ZZZZ');
        self::assertSame(404, $status);
        [$status] = $this->call($owner, 'DELETE', '/members/not-an-id');
        self::assertSame(404, $status);

        [$status] = $this->call($owner, 'DELETE', '/members/' . $this->publicId('renter'));
        self::assertSame(204, $status);
        [$status] = $this->call($owner, 'DELETE', '/members/' . $this->publicId('renter'));
        self::assertSame(404, $status);
        self::assertCount(1, $this->audit('membership.removed'));
    }

    public function testRemovedManagerCanBeInvitedAgainAndKeepsTheirRow(): void
    {
        $owner = $this->world->a->user('owner');
        $manager = $this->world->a->user('manager');
        $membership = $this->publicId('manager');
        [$status] = $this->call($owner, 'DELETE', '/members/' . $membership);
        self::assertSame(204, $status);

        $email = (string) get_userdata($manager)->user_email;
        [, $body] = $this->call($owner, 'POST', '/invitations', ['role' => 'manager', 'email' => $email]);
        $token = $body['data']['token'];
        wp_set_current_user($manager);
        $request = new WP_REST_Request('POST', '/' . Route::NAMESPACE . '/invitations/accept');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode(['token' => $token]));
        $response = rest_do_request($request);
        self::assertSame(200, $response->get_status());
        $data = $response->get_data();
        self::assertIsArray($data);
        self::assertSame($membership, $data['data']['membership_id']);
        self::assertSame(['manager', 'active'], [$this->role('manager'), $this->membershipStatus('manager')]);
        self::assertCount(1, $this->audit('membership.reactivated'));

        [, $body] = $this->call($owner, 'POST', '/invitations', ['role' => 'manager', 'email' => $email]);
        wp_set_current_user($manager);
        $request->set_body((string) wp_json_encode(['token' => $body['data']['token']]));
        $response = rest_do_request($request);
        self::assertSame(409, $response->get_status());
    }

    private function removeMembership(string $role): void
    {
        $this->db->update(
            $this->db->prefix . 'rm_memberships',
            ['status' => 'removed'],
            ['id' => $this->world->a->memberships[$role]]
        );
    }

    private function publicId(string $role, string $account = 'a'): string
    {
        return (string) $this->db->get_var($this->db->prepare(
            'SELECT public_id FROM %i WHERE id = %d',
            $this->db->prefix . 'rm_memberships',
            $this->world->{$account}->memberships[$role]
        ));
    }

    private function role(string $role): string
    {
        return (string) $this->column('role', $role);
    }

    private function membershipStatus(string $role): string
    {
        return (string) $this->column('status', $role);
    }

    private function column(string $column, string $role): ?string
    {
        return $this->db->get_var($this->db->prepare(
            'SELECT %i FROM %i WHERE id = %d',
            $column,
            $this->db->prefix . 'rm_memberships',
            $this->world->a->memberships[$role]
        ));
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
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(?int $user, string $method, string $path, ?array $body = null): array
    {
        wp_set_current_user($user ?? 0);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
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
