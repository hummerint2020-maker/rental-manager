<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support\Isolation;

/**
 * One cross-tenant call: path parameters and body that point at account B, sent by account A's user in `role`
 * (the owner unless the route is for another role, such as a renter-only route).
 */
final class IsolationAttempt
{
    /**
     * @param array<string, string> $params values for the route's named path parameters
     * @param array<string, mixed> $body
     */
    public function __construct(
        public readonly array $params,
        public readonly array $body = [],
        public readonly string $role = 'owner'
    ) {
    }
}
