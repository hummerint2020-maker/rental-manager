<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Http\Router;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Migrations\SchemaGate;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\Http\PublicProbeController;
use RentalManager\Tests\Support\Http\RouteCoverage;
use WP_REST_Response;

final class RouteCoverageTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testEveryServedRouteIsDeclaredThroughTheRouter(): void
    {
        $declared = Kernel::boot()->routes();
        $GLOBALS['wp_rest_server'] = null;
        self::assertSame([], RouteCoverage::violations(rest_get_server(), $declared));
    }

    public function testCoverageReportsRoutesThatBypassTheRouter(): void
    {
        $router = new Router(new Container(), new SchemaGate(dirname(__DIR__, 2) . '/rental-manager.php'));
        $served = new Route('GET', '/coverage-ping', PublicProbeController::class, 'ping', public: true);
        $router->add($served);
        $missing = new Route('GET', '/coverage-missing', PublicProbeController::class, 'ping', 'probes.view');
        add_action('rest_api_init', [$router, 'registerRoutes']);
        add_action('rest_api_init', static function (): void {
            register_rest_route(Route::NAMESPACE, '/coverage-rogue', [
                'methods' => 'POST',
                'callback' => static fn (): WP_REST_Response => new WP_REST_Response([]),
                'permission_callback' => '__return_true',
            ]);
            register_rest_route(Route::NAMESPACE, '/coverage-ping', [
                'methods' => 'PUT',
                'callback' => static fn (): WP_REST_Response => new WP_REST_Response([]),
                'permission_callback' => '__return_true',
            ]);
        });
        $GLOBALS['wp_rest_server'] = null;
        $declared = Kernel::boot()->routes() + [$served->id() => $served, $missing->id() => $missing];
        self::assertSame([
            'GET /coverage-missing is declared but not served.',
            'POST /coverage-rogue is served but not declared through the Router.',
            'PUT /coverage-ping is served but not declared through the Router.',
        ], RouteCoverage::violations(rest_get_server(), $declared));
    }
}
