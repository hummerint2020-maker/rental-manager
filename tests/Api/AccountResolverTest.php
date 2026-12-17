<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Audit\AuditServices;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleLoader;
use RentalManager\Kernel\Http\HttpServices;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Http\Router;
use RentalManager\Kernel\Migrations\FailureState;
use RentalManager\Kernel\Migrations\SchemaGate;
use RentalManager\Modules\Identity\Domain\RolePermissions;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\Http\ContextProbeController;
use RuntimeException;
use WP_REST_Request;
use WP_UnitTest_Factory;

final class AccountResolverTest extends DatabaseTestCase
{
    private static int $sequence = 0;

    /** @var array{id: int, public: string} */
    private array $a;
    /** @var array{id: int, public: string} */
    private array $b;
    /** @var array<string, int> */
    private array $users = [];
    /** @var array<string, int> */
    private array $memberships = [];

    protected function setUp(): void
    {
        parent::setUp();
        $gate = new SchemaGate(dirname(__DIR__, 2) . '/rental-manager.php');
        update_option(SchemaGate::VERSION_OPTION, $gate->version());
        delete_option(FailureState::OPTION);

        $this->a = $this->account('Alpha');
        $this->b = $this->account('Beta');
        foreach (['solo', 'both', 'none', 'removed'] as $name) {
            $user = (new WP_UnitTest_Factory())->user->create([
                'role' => 'rm_client', 'display_name' => ucfirst($name),
                'user_email' => $name . '-' . self::$sequence . '@example.test',
            ]);
            self::assertIsInt($user);
            $this->users[$name] = $user;
        }
        $this->memberships['solo'] = $this->membership($this->a['id'], $this->users['solo'], 'owner');
        $this->memberships['both-a'] = $this->membership($this->a['id'], $this->users['both'], 'manager');
        $this->memberships['both-b'] = $this->membership($this->b['id'], $this->users['both'], 'renter', 77);
        $this->membership($this->a['id'], $this->users['removed'], 'owner', null, 'removed');

        $root = new Container();
        AuditServices::register($root);
        HttpServices::register($root);
        $loaded = (new ModuleLoader())->load($root, dirname(__DIR__, 2) . '/src/Modules');
        $root->set(ContextProbeController::class, ContextProbeController::class, Lifetime::Scoped);
        $router = new Router($root, $gate);
        foreach ($loaded['Platform']->routes as $route) {
            self::assertInstanceOf(Route::class, $route);
            $router->add($route);
        }
        $router->add(new Route('GET', '/resolver-probe', ContextProbeController::class, 'show', 'units.view'));
        $router->add(new Route('POST', '/resolver-probe', ContextProbeController::class, 'show', 'units.manage'));
        add_action('rest_api_init', [$router, 'registerRoutes']);
        $GLOBALS['wp_rest_server'] = null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testNoHeaderAndOneMembershipUsesThatAccount(): void
    {
        [$status, $body] = $this->call('solo', 'GET', '/resolver-probe');
        self::assertSame(200, $status);
        self::assertSame(
            [
                'account' => $this->a['id'], 'membership' => $this->memberships['solo'],
                'role' => 'owner', 'renter' => null,
            ],
            $body['data']
        );
    }

    public function testNoHeaderAndSeveralMembershipsIsABadRequest(): void
    {
        [$status, $body] = $this->call('both', 'GET', '/resolver-probe');
        self::assertSame(400, $status);
        self::assertSame('account_required', $body['error']['code']);
    }

    public function testRenterContextCarriesTheRenterId(): void
    {
        [$status, $body] = $this->call('both', 'GET', '/resolver-probe', $this->b['public']);
        self::assertSame(200, $status);
        self::assertSame(
            [
                'account' => $this->b['id'], 'membership' => $this->memberships['both-b'],
                'role' => 'renter', 'renter' => 77,
            ],
            $body['data']
        );
    }

    public function testForeignUnknownMalformedAndInactiveAccountsAreNotFound(): void
    {
        $cases = [
            ['solo', $this->b['public']],
            ['solo', '01ZZZZZZZZZZZZZZZZZZZZZZZZ'],
            ['solo', 'not-a-ulid'],
            ['removed', null],
            ['removed', $this->a['public']],
            ['none', null],
        ];
        foreach ($cases as [$user, $header]) {
            [$status, $body] = $this->call($user, 'GET', '/resolver-probe', $header);
            self::assertSame(404, $status, $user . ' ' . ($header ?? 'no header'));
            self::assertSame('account_not_found', $body['error']['code']);
        }
    }

    public function testGuestsAreUnauthenticated(): void
    {
        [$status, $body] = $this->call(null, 'GET', '/resolver-probe', $this->a['public']);
        self::assertSame(401, $status);
        self::assertSame('authentication_required', $body['error']['code']);
    }

    public function testTheRoutePermissionIsCheckedForTheResolvedRole(): void
    {
        self::assertSame(200, $this->call('solo', 'POST', '/resolver-probe')[0]);
        self::assertSame(200, $this->call('both', 'POST', '/resolver-probe', $this->a['public'])[0]);
        [$status, $body] = $this->call('both', 'POST', '/resolver-probe', $this->b['public']);
        self::assertSame(403, $status);
        self::assertSame('permission_denied', $body['error']['code']);
    }

    public function testMeListsMembershipsAndTheCurrentAccountPermissions(): void
    {
        [$status, $body] = $this->call('both', 'GET', '/me');
        self::assertSame(200, $status);
        self::assertSame('Both', $body['data']['user']['display_name']);
        self::assertSame([
            [
                'id' => $this->publicId($this->memberships['both-a']), 'role' => 'manager',
                'account' => ['id' => $this->a['public'], 'name' => 'Alpha'],
            ],
            [
                'id' => $this->publicId($this->memberships['both-b']), 'role' => 'renter',
                'account' => ['id' => $this->b['public'], 'name' => 'Beta'],
            ],
        ], $body['data']['memberships']);
        self::assertNull($body['data']['current']);

        [, $body] = $this->call('both', 'GET', '/me', $this->a['public']);
        self::assertSame([
            'account_id' => $this->a['public'],
            'role' => 'manager',
            'permissions' => RolePermissions::granted('manager'),
            'locale' => 'ar',
            'currency' => 'EGP',
            'access' => ['mode' => 'full', 'banner' => null],
            'support' => null,
        ], $body['data']['current']);
        self::assertNotContains('account.users.manage', $body['data']['current']['permissions']);

        [, $body] = $this->call('solo', 'GET', '/me');
        self::assertSame('owner', $body['data']['current']['role']);
        self::assertContains('account.users.manage', $body['data']['current']['permissions']);

        [$status, $body] = $this->call('none', 'GET', '/me');
        self::assertSame(200, $status);
        self::assertSame([], $body['data']['memberships']);
        self::assertNull($body['data']['current']);

        self::assertSame(404, $this->call('solo', 'GET', '/me', $this->b['public'])[0]);
        self::assertSame(401, $this->call(null, 'GET', '/me')[0]);
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    private function call(?string $user, string $method, string $path, ?string $account = null): array
    {
        wp_set_current_user($user === null ? 0 : $this->users[$user]);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        if ($account !== null) {
            $request->set_header('X-RM-Account', $account);
        }
        $response = rest_do_request($request);
        $body = json_decode((string) wp_json_encode($response->get_data()), true);
        self::assertIsArray($body);
        return [$response->get_status(), $body];
    }

    /** @return array{id: int, public: string} */
    private function account(string $name): array
    {
        $public = self::ulid();
        $id = $this->insert('accounts', [
            'public_id' => $public, 'name' => $name, 'admin_status' => 'active',
            'created_at' => '2026-12-13 20:00:00', 'updated_at' => '2026-12-13 20:00:00',
        ]);
        $this->insert('subscriptions', [
            'account_id' => $id, 'status' => 'active',
            'plan_version_id' => (int) $this->db->get_var($this->db->prepare(
                'SELECT MIN(id) FROM %i',
                $this->db->prefix . 'rm_plan_versions'
            )),
            'created_at' => '2026-12-13 20:00:00', 'updated_at' => '2026-12-13 20:00:00',
        ]);
        return ['id' => $id, 'public' => $public];
    }

    private function membership(
        int $account,
        int $user,
        string $role,
        ?int $renter = null,
        string $status = 'active'
    ): int {
        return $this->insert('memberships', [
            'public_id' => self::ulid(), 'account_id' => $account, 'user_id' => $user, 'role' => $role,
            'status' => $status, 'renter_id' => $renter,
            'created_at' => '2026-12-13 20:00:00', 'updated_at' => '2026-12-13 20:00:00',
        ]);
    }

    private function publicId(int $membership): string
    {
        return (string) $this->db->get_var($this->db->prepare(
            'SELECT public_id FROM %i WHERE id = %d',
            $this->db->prefix . 'rm_memberships',
            $membership
        ));
    }

    /** @param array<string, int|string|null> $values */
    private function insert(string $table, array $values): int
    {
        if ($this->db->insert($this->db->prefix . 'rm_' . $table, $values) === false) {
            throw new RuntimeException($this->db->last_error);
        }
        return (int) $this->db->insert_id;
    }

    private static function ulid(): string
    {
        return '01RESXZVER' . str_pad((string) ++self::$sequence, 16, '0', STR_PAD_LEFT);
    }
}
