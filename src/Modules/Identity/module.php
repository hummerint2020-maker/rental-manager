<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\Authorizer;
use RentalManager\Modules\Identity\Api\Memberships;
use RentalManager\Modules\Identity\Api\UserMemberships;
use RentalManager\Modules\Identity\Application\AccessModes;
use RentalManager\Modules\Identity\Application\FullAccessModes;
use RentalManager\Modules\Identity\Infrastructure\CrossAccount\WpdbUserMemberships;
use RentalManager\Modules\Identity\Infrastructure\WpdbMemberships;

return new ModuleDefinition('Identity', static function (Container $root): void {
    $root->set(AccessModes::class, new FullAccessModes());
    $root->factory(Authorizer::class, static function (Container $container): Authorizer {
        /** @var AccessModes $modes */
        $modes = $container->get(AccessModes::class);
        return new Authorizer($modes);
    });
    $root->factory(UserMemberships::class, static function (Container $container): UserMemberships {
        /** @var Connection $connection */
        $connection = $container->get(Connection::class);
        /** @var TablePrefix $prefix */
        $prefix = $container->get(TablePrefix::class);
        return new WpdbUserMemberships($connection, $prefix->table('memberships'));
    });
    $root->factory(Memberships::class, static function (Container $scope): Memberships {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var Clock $clock */
        $clock = $scope->get(Clock::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        return new WpdbMemberships($connection, $context, $prefix->table('memberships'), $clock, $ids);
    }, Lifetime::Scoped);
});
