<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Container;

use Closure;

/** Module metadata: services and hooks are closures; routes, listeners, jobs and restore probes are read by the Kernel. */
final class ModuleDefinition
{
    /**
     * @param null|Closure(Container): void $services Registration only; do not resolve services here.
     * @param list<mixed> $routes
     * @param list<mixed> $migrations
     * @param list<mixed> $listeners
     * @param list<mixed> $jobs
     * @param null|Closure(Container): void $hooks Runs once at boot, after every module's services are
     *        registered, to add WordPress hooks (admin pages, filters). Keep WordPress calls in Infrastructure.
     * @param list<mixed> $restoreProbes `['key' => …, 'service' => RestoreProbe class]` checks run after a restore
     */
    public function __construct(
        public readonly string $name,
        public readonly ?Closure $services = null,
        public readonly array $routes = [],
        public readonly array $migrations = [],
        public readonly array $listeners = [],
        public readonly array $jobs = [],
        public readonly ?Closure $hooks = null,
        public readonly array $restoreProbes = []
    ) {
    }
}
