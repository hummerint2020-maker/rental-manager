<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Settings\Api\AccountSettingsInitializer;
use RentalManager\Modules\Settings\Infrastructure\WpdbAccountSettings;

return new ModuleDefinition('Settings', static function (Container $root): void {
    $root->factory(AccountSettingsInitializer::class, static function (Container $scope): AccountSettingsInitializer {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var Clock $clock */
        $clock = $scope->get(Clock::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        return new WpdbAccountSettings($connection, $context, $prefix->table('account_settings'), $clock);
    }, Lifetime::Scoped);
});
