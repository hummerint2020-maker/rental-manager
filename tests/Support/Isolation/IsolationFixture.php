<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support\Isolation;

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\World;

/**
 * Modules plug in one fixture per resource: it seeds the resource in account B of the World and says
 * which ids to send. Put fixture files in tests/Support/Isolation/Fixtures; each returns an instance.
 */
interface IsolationFixture
{
    /** @return list<string> route ids such as "GET /units/(?P<id>[^/]+)" */
    public function routes(): array;

    public function attempt(Route $route, World $world): IsolationAttempt;
}
