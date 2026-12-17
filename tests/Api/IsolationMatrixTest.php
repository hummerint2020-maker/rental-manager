<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Audit\AuditServices;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Http\HttpServices;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Http\RouteAuthorizer;
use RentalManager\Kernel\Http\Router;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Migrations\FailureState;
use RentalManager\Kernel\Migrations\SchemaGate;
use RentalManager\Modules\Identity\Domain\RolePermissions;
use RentalManager\Modules\Identity\Domain\Scope;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\FixtureSchema;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\Isolation\IsolationMatrix;
use RentalManager\Tests\Support\Isolation\IsolationProbeController;
use RentalManager\Tests\Support\Isolation\WorldAuthorizer;
use RentalManager\Tests\Support\World;

final class IsolationMatrixTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testEveryAccountRouteAnswers404ForAnotherAccountsIds(): void
    {
        $routes = Kernel::boot()->routes();
        $GLOBALS['wp_rest_server'] = null;
        $fixtures = IsolationMatrix::discover(dirname(__DIR__) . '/Support/Isolation/Fixtures');
        $matrix = new IsolationMatrix($this->db, $fixtures);
        self::assertSame([], $matrix->run($routes, new World($this->db)));
        self::assertSame(count(IsolationMatrix::targets($routes)), $matrix->executed());
    }

    public function testAnAccountantReadsNothingOfAnotherAccount(): void
    {
        $routes = Kernel::boot()->routes();
        $GLOBALS['wp_rest_server'] = null;
        $world = new World($this->db);
        $accountant = $world->member($world->a, 'accountant')['user'];
        $reads = array_filter(
            $routes,
            static fn (Route $route): bool => $route->method === 'GET' && $route->permission !== null
                && in_array($route->permission, RolePermissions::permissions(), true)
                && RolePermissions::scope('accountant', $route->permission) !== Scope::None
        );
        $fixtures = IsolationMatrix::discover(dirname(__DIR__) . '/Support/Isolation/Fixtures');
        $matrix = new IsolationMatrix($this->db, $fixtures);
        self::assertSame([], $matrix->run($reads, $world, $accountant));
        self::assertGreaterThan(10, $matrix->executed());
    }

    public function testMatrixReportsLeakingReadsWritesAndMissingFixtures(): void
    {
        $world = new World($this->db);
        $gate = new SchemaGate(dirname(__DIR__, 2) . '/rental-manager.php');
        update_option(SchemaGate::VERSION_OPTION, $gate->version());
        delete_option(FailureState::OPTION);

        $root = new Container();
        AuditServices::register($root);
        HttpServices::register($root);
        $root->set(RouteAuthorizer::class, new WorldAuthorizer($world));
        $root->set(IsolationProbeController::class, IsolationProbeController::class, Lifetime::Scoped);
        $router = new Router($root, $gate);
        $probe = IsolationProbeController::class;
        $id = '(?P<id>[^/]+)';
        $routes = [
            new Route('GET', '/isolation-probes/' . $id, $probe, 'show', 'renters.view'),
            new Route('GET', '/isolation-leaks/' . $id, $probe, 'leak', 'renters.view'),
            new Route('POST', '/isolation-writes/' . $id, $probe, 'touch', 'renters.edit'),
            new Route('GET', '/isolation-uncovered/' . $id, $probe, 'show', 'renters.view'),
            new Route('GET', '/isolation-list', $probe, 'show', 'renters.view'),
        ];
        $declared = [];
        foreach ($routes as $route) {
            $router->add($route);
            $declared[$route->id()] = $route;
        }
        add_action('rest_api_init', [$router, 'registerRoutes']);
        $GLOBALS['wp_rest_server'] = null;

        $fixture = new class ($this->db) implements IsolationFixture {
            public function __construct(private readonly \wpdb $db)
            {
            }

            public function routes(): array
            {
                return [
                    'GET /isolation-probes/(?P<id>[^/]+)',
                    'GET /isolation-leaks/(?P<id>[^/]+)',
                    'POST /isolation-writes/(?P<id>[^/]+)',
                ];
            }

            public function attempt(Route $route, World $world): IsolationAttempt
            {
                $publicId = $this->db->get_var($this->db->prepare(
                    'SELECT public_id FROM %i WHERE account_id = %d AND id = %d',
                    FixtureSchema::table($this->db, 'renters'),
                    $world->b->id,
                    $world->b->renterId
                ));
                return new IsolationAttempt(['id' => (string) $publicId]);
            }
        };
        $matrix = new IsolationMatrix($this->db, [$fixture]);
        self::assertSame([
            'GET /isolation-leaks/(?P<id>[^/]+) answered 200 instead of 404.',
            'POST /isolation-writes/(?P<id>[^/]+) changed data while answering another account.',
            'GET /isolation-uncovered/(?P<id>[^/]+) has no isolation fixture.',
        ], $matrix->run($declared, $world));
        self::assertSame(3, $matrix->executed());
    }
}
