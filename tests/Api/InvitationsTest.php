<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

final class InvitationsTest extends DatabaseTestCase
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
        unset($_COOKIE[LOGGED_IN_COOKIE]);
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testOwnerCreatesListsAndRevokesAManagerInvitation(): void
    {
        $owner = $this->world->a->user('owner');
        [$status, $body] = $this->call(
            $owner,
            'POST',
            '/invitations',
            ['role' => 'manager', 'email' => 'New@Example.test']
        );
        self::assertSame(201, $status);
        $invitation = $body['data'];
        self::assertSame('manager', $invitation['role']);
        self::assertSame('new@example.test', $invitation['email']);
        self::assertSame('pending', $invitation['status']);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $invitation['token']);

        $row = $this->db->get_row($this->db->prepare(
            'SELECT token_hash, account_id FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_invitations',
            $invitation['id']
        ), ARRAY_A);
        self::assertSame(hash('sha256', $invitation['token']), $row['token_hash']);
        self::assertSame($this->world->a->id, (int) $row['account_id']);
        self::assertStringNotContainsString($invitation['token'], (string) wp_json_encode($row));

        [$status, $body] = $this->call($owner, 'GET', '/invitations');
        self::assertSame(200, $status);
        self::assertSame([$invitation['id']], array_column($body['data'], 'id'));
        self::assertArrayNotHasKey('token', $body['data'][0]);
        $other = $this->call($this->world->b->user('owner'), 'GET', '/invitations', null, $this->world->b->publicId);
        self::assertSame([], $other[1]['data']);

        $manager = $this->world->a->user('manager');
        $denied = $this->call($manager, 'POST', '/invitations', ['role' => 'manager', 'email' => 'x@example.test']);
        self::assertSame(403, $denied[0]);
        self::assertSame(403, $this->call($manager, 'GET', '/invitations')[0]);
        [$status, $body] = $this->call(
            $owner,
            'POST',
            '/invitations',
            ['role' => 'renter', 'email' => 'r@example.test']
        );
        self::assertSame(400, $status);
        self::assertSame('validation_failed', $body['error']['code']);
        self::assertSame(400, $this->call($owner, 'POST', '/invitations', ['role' => 'manager'])[0]);
        self::assertSame(400, $this->call($owner, 'POST', '/invitations', ['role' => 'manager', 'mobile' => '123'])[0]);

        self::assertSame(204, $this->call($owner, 'DELETE', '/invitations/' . $invitation['id'])[0]);
        self::assertSame([], $this->call($owner, 'GET', '/invitations')[1]['data']);
        [$status, $body] = $this->call($owner, 'DELETE', '/invitations/' . $invitation['id']);
        self::assertSame(409, $status);
        self::assertSame('invitation_not_pending', $body['error']['code']);
        self::assertSame(404, $this->call($owner, 'DELETE', '/invitations/01ZZZZZZZZZZZZZZZZZZZZZZZZ')[0]);

        $actions = $this->db->get_col($this->db->prepare(
            'SELECT action FROM %i WHERE account_id = %d ORDER BY id',
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id
        ));
        self::assertSame(['invitation.created', 'invitation.revoked'], $actions);
    }

    public function testStaffLimitCountsOwnersManagersAndPendingInvitations(): void
    {
        // Owner and manager hold two seats; an override of 3 (DOMAIN §16) leaves room for one invitation.
        $this->world->override($this->world->a, 'users.max', 3);
        $owner = $this->world->a->user('owner');
        $invite = fn (string $email): array => $this->call(
            $owner,
            'POST',
            '/invitations',
            ['role' => 'manager', 'email' => $email]
        );
        [, $first] = $invite('one@example.test');
        [$status, $body] = $invite('two@example.test');
        self::assertSame(422, $status);
        self::assertSame('limit_reached', $body['error']['code']);
        self::assertSame(['key' => 'users.max', 'limit' => 3], $body['error']['details']);

        // Revoking the pending invitation frees its seat; account B keeps its plan's own limit.
        self::assertSame(204, $this->call($owner, 'DELETE', '/invitations/' . $first['data']['id'])[0]);
        self::assertSame(201, $invite('two@example.test')[0]);
        [$status] = $this->call(
            $this->world->b->user('owner'),
            'POST',
            '/invitations',
            ['role' => 'manager', 'email' => 'b@example.test'],
            $this->world->b->publicId
        );
        self::assertSame(201, $status);
    }

    public function testNewUserAcceptsByEmailOnceAndCanSignIn(): void
    {
        $token = $this->invite(['email' => 'fresh@example.test']);
        [$status, $body] = $this->call(null, 'POST', '/invitations/accept', [
            'token' => $token, 'password' => '  long secret ', 'display_name' => 'Fresh Manager',
        ]);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        $user = get_user_by('email', 'fresh@example.test');
        self::assertNotFalse($user);
        self::assertSame('Fresh Manager', $user->display_name);
        self::assertSame(['rm_client'], $user->roles);
        $membership = $this->db->get_row($this->db->prepare(
            'SELECT account_id, role, status, public_id FROM %i WHERE user_id = %d',
            $this->db->prefix . 'rm_memberships',
            $user->ID
        ), ARRAY_A);
        self::assertSame([(string) $this->world->a->id, 'manager', 'active', $body['data']['membership_id']], [
            $membership['account_id'], $membership['role'], $membership['status'], $membership['public_id'],
        ]);

        [$status, $body] = $this->call(null, 'POST', '/invitations/accept', [
            'token' => $token, 'password' => 'another secret',
        ]);
        self::assertSame(404, $status);
        self::assertSame('invitation_invalid', $body['error']['code']);

        [$status, $body] = $this->call(null, 'POST', '/auth/login', [
            'identifier' => 'FRESH@example.test', 'password' => '  long secret ',
        ]);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertIsString($body['data']['nonce']);
        self::assertSame($user->ID, get_current_user_id());
        self::assertSame(1, wp_verify_nonce($body['data']['nonce'], 'wp_rest'), 'Nonce belongs to the new session.');
        self::assertNotSame('', wp_get_session_token());

        self::assertSame(204, $this->call(null, 'POST', '/auth/logout')[0]);
        self::assertSame(0, get_current_user_id());
        self::assertSame(204, $this->call(null, 'POST', '/auth/logout')[0], 'Signing out twice is harmless.');
    }

    public function testMobileOnlyInvitationUsesAPlaceholderEmailAndMobileSignIn(): void
    {
        $token = $this->invite(['mobile' => '010 1234 5678']);
        [$status] = $this->call(null, 'POST', '/invitations/accept', [
            'token' => $token, 'password' => 'mobile secret', 'display_name' => 'Mobile Manager',
        ]);
        self::assertSame(200, $status);
        $userId = (int) $this->db->get_var($this->db->prepare(
            'SELECT user_id FROM %i WHERE type = %s AND value = %s',
            $this->db->prefix . 'rm_login_identifiers',
            'mobile',
            '+201012345678'
        ));
        self::assertGreaterThan(0, $userId);
        $user = get_userdata($userId);
        self::assertNotFalse($user);
        self::assertMatchesRegularExpression('/^u-[0-9a-z]{26}@users\.invalid$/D', $user->user_email);

        foreach (['01012345678', '+201012345678', '00201012345678'] as $identifier) {
            wp_set_current_user(0);
            [$status] = $this->call(null, 'POST', '/auth/login', [
                'identifier' => $identifier, 'password' => 'mobile secret',
            ]);
            self::assertSame(200, $status, $identifier);
        }

        [$status, $wrong] = $this->call(null, 'POST', '/auth/login', [
            'identifier' => '01012345678', 'password' => 'not it',
        ]);
        self::assertSame(401, $status);
        [$status, $unknown] = $this->call(null, 'POST', '/auth/login', [
            'identifier' => '01099999999', 'password' => 'not it',
        ]);
        self::assertSame(401, $status);
        [$status, $email] = $this->call(null, 'POST', '/auth/login', [
            'identifier' => 'nobody@example.test', 'password' => 'not it',
        ]);
        self::assertSame(401, $status);
        foreach ([$wrong, $unknown, $email] as $body) {
            self::assertSame('invalid_credentials', $body['error']['code']);
            self::assertSame($wrong['error']['message'], $body['error']['message']);
        }
    }

    public function testExpiredRevokedAndMalformedTokensAreRejectedAlike(): void
    {
        $expired = $this->invite(['email' => 'late@example.test']);
        $this->db->query($this->db->prepare(
            'UPDATE %i SET expires_at = %s WHERE token_hash = %s',
            $this->db->prefix . 'rm_invitations',
            gmdate('Y-m-d H:i:s', time() - 60),
            hash('sha256', $expired)
        ));
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call(
            $owner,
            'POST',
            '/invitations',
            ['role' => 'manager', 'email' => 'gone@example.test']
        );
        $this->call($owner, 'DELETE', '/invitations/' . $body['data']['id']);
        $revoked = $body['data']['token'];

        foreach ([$expired, $revoked, 'short', str_repeat('A', 43)] as $token) {
            [$status, $body] = $this->call(null, 'POST', '/invitations/accept', [
                'token' => $token, 'password' => 'some secret', 'display_name' => 'Someone',
            ]);
            self::assertSame(404, $status, $token);
            self::assertSame('invitation_invalid', $body['error']['code']);
        }
        self::assertFalse(get_user_by('email', 'late@example.test'));
        self::assertFalse(get_user_by('email', 'gone@example.test'));
    }

    public function testExistingContactsSignInFirstAndMembersCannotJoinTwice(): void
    {
        $other = $this->world->b->user('owner');
        $email = get_userdata($other)->user_email;
        $token = $this->invite(['email' => $email]);
        [$status, $body] = $this->call(null, 'POST', '/invitations/accept', [
            'token' => $token, 'password' => 'some secret', 'display_name' => 'Taken',
        ]);
        self::assertSame(409, $status);
        self::assertSame('sign_in_required', $body['error']['code']);

        [$status] = $this->call($other, 'POST', '/invitations/accept', ['token' => $token]);
        self::assertSame(200, $status);
        self::assertSame(1, (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d AND user_id = %d AND role = %s',
            $this->db->prefix . 'rm_memberships',
            $this->world->a->id,
            $other,
            'manager'
        )));

        $member = $this->world->a->user('manager');
        $again = $this->invite(['email' => 'someone-else@example.test']);
        [$status, $body] = $this->call($member, 'POST', '/invitations/accept', ['token' => $again]);
        self::assertSame(409, $status);
        self::assertSame('already_member', $body['error']['code']);
        self::assertSame('pending', $this->db->get_var($this->db->prepare(
            'SELECT status FROM %i WHERE token_hash = %s',
            $this->db->prefix . 'rm_invitations',
            hash('sha256', $again)
        )));
    }

    /** @param array<string, string> $contact */
    private function invite(array $contact): string
    {
        [$status, $body] = $this->call(
            $this->world->a->user('owner'),
            'POST',
            '/invitations',
            ['role' => 'manager'] + $contact
        );
        self::assertSame(201, $status, (string) wp_json_encode($body));
        return $body['data']['token'];
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(
        ?int $user,
        string $method,
        string $path,
        ?array $body = null,
        ?string $account = null
    ): array {
        if ($user !== null) {
            wp_set_current_user($user);
        } elseif (!str_starts_with($path, '/auth/')) {
            wp_set_current_user(0);
        }
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        if ($user !== null && !str_starts_with($path, '/invitations/accept')) {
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
