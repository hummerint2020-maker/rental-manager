<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Tenancy\AccountContext;
use wpdb;

final class HttpServices
{
    public static function register(Container $root): void
    {
        // Identity replaces this binding with the real pipeline in Phase 2; until then nothing non-public is reachable.
        $root->set(RouteAuthorizer::class, FailClosedAuthorizer::class);
        $root->factory(RateLimiter::class, static function (Container $c): RateLimiter {
            /** @var Connection $connection */
            $connection = $c->get(Connection::class);
            /** @var Clock $clock */
            $clock = $c->get(Clock::class);
            /** @var wpdb $db */
            $db = $GLOBALS['wpdb'];
            return new RateLimiter($connection, $db->prefix . 'rm_rate_limits', $clock);
        });
        $root->factory(IdempotencyStore::class, static function (Container $scope): IdempotencyStore {
            /** @var Connection $connection */
            $connection = $scope->get(Connection::class);
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var wpdb $db */
            $db = $GLOBALS['wpdb'];
            return new IdempotencyStore($connection, $context, $db->prefix . 'rm_idempotency_keys');
        }, Lifetime::Scoped);
    }
}
