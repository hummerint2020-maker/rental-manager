<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use RentalManager\Kernel\Audit\AuditRequest;
use RentalManager\Kernel\Audit\AuditServices;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\ModuleLoader;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\SavepointTransaction;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Application\RemoveMembership;
use RentalManager\Modules\Identity\Infrastructure\WordPress\ClientRole;
use RentalManager\Modules\Identity\Infrastructure\WordPress\Hardening;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;
use WP_Session_Tokens;
use WP_UnitTest_Factory;

final class WordPressHardeningTest extends DatabaseTestCase
{
    private World $world;
    private int $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = new World($this->db);
        $admin = (new WP_UnitTest_Factory())->user->create(['role' => 'administrator']);
        self::assertIsInt($admin);
        $this->admin = $admin;
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        $GLOBALS['current_screen'] = null;
        $GLOBALS['pagenow'] = 'index.php';
        parent::tearDown();
    }

    public function testClientRoleHasOnlyReadAndIsResetIfWidened(): void
    {
        ClientRole::ensure();
        $role = get_role('rm_client');
        self::assertNotNull($role);
        self::assertSame(['read' => true], $role->capabilities);
        $role->add_cap('edit_posts');
        $role->add_cap('upload_files');
        ClientRole::ensure();
        $role = get_role('rm_client');
        self::assertNotNull($role);
        self::assertSame(['read'], array_keys(array_filter($role->capabilities)));
        self::assertSame(['read' => true], $role->capabilities);
    }

    public function testClientsAreSentFromWpAdminToTheAppAndLoseTheAdminBar(): void
    {
        $hardening = new Hardening();
        set_current_screen('dashboard');
        wp_set_current_user($this->world->a->user('owner'));
        self::assertSame(home_url('/app/'), $hardening->adminRedirect());
        self::assertFalse(apply_filters('show_admin_bar', true));

        $GLOBALS['pagenow'] = 'admin-post.php';
        self::assertNull($hardening->adminRedirect());
        $GLOBALS['pagenow'] = 'index.php';
        add_filter('wp_doing_ajax', '__return_true');
        self::assertNull($hardening->adminRedirect());
        remove_filter('wp_doing_ajax', '__return_true');

        wp_set_current_user($this->admin);
        self::assertNull($hardening->adminRedirect());
        self::assertTrue(apply_filters('show_admin_bar', true));

        $GLOBALS['current_screen'] = null;
        wp_set_current_user($this->world->a->user('owner'));
        self::assertNull($hardening->adminRedirect(), 'Front-end requests are left alone.');
    }

    public function testCoreUserMediaAndCommentEndpointsAreForAdministratorsOnly(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        $client = $this->world->a->user('owner');
        $routes = ['/wp/v2/users', '/wp/v2/users/me', '/wp/v2/users/' . $client, '/wp/v2/media', '/wp/v2/comments'];
        foreach ($routes as $route) {
            wp_set_current_user($client);
            self::assertSame(403, rest_do_request(new WP_REST_Request('GET', $route))->get_status(), $route);
            wp_set_current_user(0);
            self::assertSame(401, rest_do_request(new WP_REST_Request('GET', $route))->get_status(), $route);
        }
        wp_set_current_user($client);
        self::assertSame(200, rest_do_request(new WP_REST_Request('GET', '/wp/v2/posts'))->get_status());
        wp_set_current_user($this->admin);
        self::assertSame(200, rest_do_request(new WP_REST_Request('GET', '/wp/v2/users'))->get_status());
    }

    public function testAuthorEnumerationXmlRpcAndApplicationPasswordsAreClosed(): void
    {
        wp_set_current_user(0);
        $vars = apply_filters('request', ['author' => '1']);
        self::assertArrayNotHasKey('author', $vars);
        self::assertSame('404', $vars['error']);
        self::assertArrayNotHasKey('author_name', apply_filters('request', ['author_name' => 'admin']));
        self::assertSame(['p' => '5'], apply_filters('request', ['p' => '5']));
        self::assertFalse(apply_filters('wp_sitemaps_add_provider', new \stdClass(), 'users'));

        self::assertFalse(apply_filters('xmlrpc_enabled', true));
        self::assertSame([], apply_filters('xmlrpc_methods', ['wp.getUsers' => 'callback']));

        $client = get_userdata($this->world->a->user('owner'));
        $admin = get_userdata($this->admin);
        self::assertFalse(apply_filters('wp_is_application_passwords_available_for_user', true, $client));
        self::assertTrue(apply_filters('wp_is_application_passwords_available_for_user', true, $admin));

        wp_set_current_user($this->admin);
        self::assertSame(['author' => '1'], apply_filters('request', ['author' => '1']));
    }

    public function testRemovingTheLastMembershipEndsSessionsButNotTheLastOwner(): void
    {
        $manager = $this->world->a->user('manager');
        $both = $this->world->b->user('owner');
        $this->db->insert($this->db->prefix . 'rm_memberships', [
            'public_id' => '01SESS10N000000000000000AB', 'account_id' => $this->world->a->id, 'user_id' => $both,
            'role' => 'manager', 'status' => 'active', 'created_at' => gmdate('Y-m-d H:i:s'),
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        foreach ([$manager, $both] as $user) {
            WP_Session_Tokens::get_instance($user)->create(time() + 3600);
        }

        $remove = $this->remover();
        $remove($this->membershipPublicId($this->world->a->memberships['manager']));
        $remove('01SESS10N000000000000000AB');

        self::assertSame([], WP_Session_Tokens::get_instance($manager)->get_all());
        self::assertCount(1, WP_Session_Tokens::get_instance($both)->get_all(), 'Still a member of account B.');
        self::assertSame('removed', $this->db->get_var($this->db->prepare(
            'SELECT status FROM %i WHERE id = %d',
            $this->db->prefix . 'rm_memberships',
            $this->world->a->memberships['manager']
        )));
        self::assertSame(['membership.removed', 'membership.removed'], $this->db->get_col($this->db->prepare(
            'SELECT action FROM %i WHERE account_id = %d ORDER BY id',
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id
        )));

        try {
            $remove($this->membershipPublicId($this->world->a->memberships['owner']));
            self::fail('The last owner was removed.');
        } catch (DomainRuleException $error) {
            self::assertSame('last_owner', $error->errorCode());
        }
        $this->expectException(NotFound::class);
        $remove($this->membershipPublicId($this->world->b->memberships['manager']));
    }

    private function remover(): RemoveMembership
    {
        $root = new Container();
        AuditServices::register($root);
        (new ModuleLoader())->load($root, dirname(__DIR__, 2) . '/src/Modules');
        $root->set(Connection::class, new Connection($this->db, new SavepointTransaction()));
        $root->set(AuditRequest::class, new AuditRequest('hardening-request', '192.0.2.20'));
        $owner = $this->world->a->user('owner');
        $scope = $root->scope(new AccountContext(
            $this->world->a->id,
            $owner,
            $this->world->a->memberships['owner'],
            'owner',
            'user'
        ));
        $remove = $scope->get(RemoveMembership::class);
        self::assertInstanceOf(RemoveMembership::class, $remove);
        return $remove;
    }

    private function membershipPublicId(int $id): string
    {
        return (string) $this->db->get_var($this->db->prepare(
            'SELECT public_id FROM %i WHERE id = %d',
            $this->db->prefix . 'rm_memberships',
            $id
        ));
    }
}
