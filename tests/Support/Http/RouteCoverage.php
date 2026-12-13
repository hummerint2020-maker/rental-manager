<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support\Http;

use Closure;
use ReflectionFunction;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Http\Router;
use WP_REST_Server;

/** Compares what WordPress serves under rental-manager/v1 with the routes declared through the Router. */
final class RouteCoverage
{
    /**
     * @param array<string, Route> $declared
     * @return list<string> human-readable violations, empty when every route is covered
     */
    public static function violations(WP_REST_Server $server, array $declared): array
    {
        $violations = [];
        $served = [];
        $index = '/' . Route::NAMESPACE;
        foreach ($server->get_routes(Route::NAMESPACE) as $path => $handlers) {
            if ($path === $index) {
                continue; // The namespace index WordPress adds for discovery.
            }
            foreach ($handlers as $handler) {
                $methods = array_keys(is_array($handler['methods'] ?? null) ? $handler['methods'] : []);
                foreach ($methods as $method) {
                    $id = $method . ' ' . substr($path, strlen($index));
                    $served[$id] = true;
                    if (!isset($declared[$id])) {
                        $violations[] = $id . ' is served but not declared through the Router.';
                        continue;
                    }
                    if (!self::isRouterCallback($handler['callback'] ?? null)) {
                        $violations[] = $id . ' is not dispatched by the Router.';
                    }
                }
            }
        }
        foreach ($declared as $id => $route) {
            if (($route->permission === null) === !$route->public) {
                $violations[] = $id . ' must declare exactly one of a permission or public access.';
            }
            if (!isset($served[$id])) {
                $violations[] = $id . ' is declared but not served.';
            }
        }
        sort($violations);
        return $violations;
    }

    private static function isRouterCallback(mixed $callback): bool
    {
        return $callback instanceof Closure && (new ReflectionFunction($callback))->getClosureThis() instanceof Router;
    }
}
