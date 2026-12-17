<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support\Isolation;

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\World;
use RuntimeException;
use WP_REST_Request;
use wpdb;

/**
 * Calls every account route as account A's owner (or the role the fixture names) with account B's public ids and
 * expects 404 and no change to any Rental Manager table. Control-plane counters (rate limits) are not compared.
 */
final class IsolationMatrix
{
    private const PARAMETER = '/\(\?P<([A-Za-z_][A-Za-z0-9_]*)>(?:[^()]|\([^()]*\))*\)/';

    /** @var array<string, IsolationFixture> */
    private array $fixtures = [];
    private int $executed = 0;

    /** @param list<IsolationFixture> $fixtures */
    public function __construct(private readonly wpdb $db, array $fixtures)
    {
        foreach ($fixtures as $fixture) {
            foreach ($fixture->routes() as $id) {
                if (isset($this->fixtures[$id])) {
                    throw new RuntimeException('Two isolation fixtures cover ' . $id);
                }
                $this->fixtures[$id] = $fixture;
            }
        }
    }

    /** @return list<IsolationFixture> */
    public static function discover(string $directory): array
    {
        $fixtures = [];
        foreach (glob($directory . '/*.php') ?: [] as $file) {
            $fixture = require $file;
            if (!$fixture instanceof IsolationFixture) {
                throw new RuntimeException(basename($file) . ' must return an IsolationFixture.');
            }
            $fixtures[] = $fixture;
        }
        return $fixtures;
    }

    /**
     * Every non-public route that addresses a resource by a path parameter needs an isolation case.
     *
     * @param array<string, Route> $routes
     * @return array<string, Route>
     */
    public static function targets(array $routes): array
    {
        return array_filter(
            $routes,
            static fn (Route $route): bool => !$route->public && preg_match(self::PARAMETER, $route->path) === 1
        );
    }

    /**
     * @param array<string, Route> $routes
     * @param int|null $asUser a member of account A to call every route as, in place of the fixture's role
     * @return list<string> violations
     */
    public function run(array $routes, World $world, ?int $asUser = null): array
    {
        $violations = [];
        $this->executed = 0;
        foreach (self::targets($routes) as $id => $route) {
            $fixture = $this->fixtures[$id] ?? null;
            if ($fixture === null) {
                $violations[] = $id . ' has no isolation fixture.';
                continue;
            }
            $attempt = $fixture->attempt($route, $world);
            $before = $this->snapshot();
            $response = $this->call($route, $attempt, $world, $asUser);
            ++$this->executed;
            if ($response->get_status() !== 404) {
                $violations[] = sprintf('%s answered %d instead of 404.', $id, $response->get_status());
            }
            if ($this->snapshot() !== $before) {
                $violations[] = $id . ' changed data while answering another account.';
            }
        }
        return $violations;
    }

    public function executed(): int
    {
        return $this->executed;
    }

    private function call(Route $route, IsolationAttempt $attempt, World $world, ?int $asUser): \WP_REST_Response
    {
        $path = preg_replace_callback(self::PARAMETER, static function (array $match) use ($attempt): string {
            return rawurlencode($attempt->params[$match[1]] ?? throw new RuntimeException(
                'Isolation attempt is missing path parameter ' . $match[1]
            ));
        }, $route->path);
        wp_set_current_user($asUser ?? $world->a->user($attempt->role));
        $request = new WP_REST_Request($route->method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $world->a->publicId);
        if ($route->idempotent) {
            $request->set_header('Idempotency-Key', 'isolation-' . bin2hex(random_bytes(8)));
        }
        if ($route->method !== 'GET') {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode((object) $attempt->body));
        }
        $response = rest_do_request($request);
        wp_set_current_user(0);
        return $response;
    }

    /** @return array<string, string> table => hash of its rows */
    private function snapshot(): array
    {
        $prefix = $this->db->esc_like($this->db->prefix . 'rm_') . '%';
        /** @var list<string> $tables */
        $tables = $this->db->get_col($this->db->prepare('SHOW TABLES LIKE %s', $prefix));
        $hashes = [];
        foreach ($tables as $table) {
            if ($table === $this->db->prefix . 'rm_rate_limits') {
                continue;
            }
            $rows = $this->db->get_results($this->db->prepare('SELECT * FROM %i', $table), ARRAY_A);
            if (!is_array($rows)) {
                throw new RuntimeException('Cannot read ' . $table);
            }
            $lines = array_map(static fn (array $row): string => (string) wp_json_encode($row), $rows);
            sort($lines);
            $hashes[$table] = hash('sha256', implode("\n", $lines));
        }
        ksort($hashes);
        return $hashes;
    }
}
