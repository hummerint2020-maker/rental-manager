<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Outbox\DueEvents;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Platform\Application\AccountActivation;
use RentalManager\Modules\Platform\Application\InitializeAccount;
use RentalManager\Modules\Platform\Infrastructure\AccountProvisioner;
use RentalManager\Modules\Platform\Infrastructure\Admin\AccountsAdminPage;
use RentalManager\Modules\Platform\Infrastructure\CrossAccount\DueOutboxEvents;
use RentalManager\Modules\Platform\Infrastructure\WpdbAccountActivation;

return new ModuleDefinition(
    'Platform',
    static function (Container $root): void {
        $root->set(DueEvents::class, DueOutboxEvents::class);
        $root->factory(AccountProvisioner::class, static function (Container $c): AccountProvisioner {
            /** @var Connection $connection */
            $connection = $c->get(Connection::class);
            /** @var TablePrefix $prefix */
            $prefix = $c->get(TablePrefix::class);
            /** @var Clock $clock */
            $clock = $c->get(Clock::class);
            /** @var Ulid $ids */
            $ids = $c->get(Ulid::class);
            return new AccountProvisioner($c, $connection, $prefix->table('accounts'), $clock, $ids);
        });
        $root->factory(AccountActivation::class, static function (Container $scope): AccountActivation {
            /** @var Connection $connection */
            $connection = $scope->get(Connection::class);
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var TablePrefix $prefix */
            $prefix = $scope->get(TablePrefix::class);
            /** @var Clock $clock */
            $clock = $scope->get(Clock::class);
            return new WpdbAccountActivation($connection, $context, $prefix->table('accounts'), $clock);
        }, Lifetime::Scoped);
        $root->set(InitializeAccount::class, InitializeAccount::class, Lifetime::Scoped);
    },
    hooks: static function (Container $root): void {
        AccountsAdminPage::register($root);
    }
);
