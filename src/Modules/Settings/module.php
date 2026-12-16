<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Jobs\AccountToday;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Settings\Api\AccountLocales;
use RentalManager\Modules\Settings\Api\AccountRules;
use RentalManager\Modules\Settings\Api\AccountSettingsInitializer;
use RentalManager\Modules\Settings\Api\DocumentIssuer;
use RentalManager\Modules\Settings\Infrastructure\CrossAccount\WpdbAccountLocales;
use RentalManager\Modules\Settings\Application\GetSettings;
use RentalManager\Modules\Settings\Application\SettingsStore;
use RentalManager\Modules\Settings\Application\UpdateSettings;
use RentalManager\Modules\Settings\Infrastructure\SettingsCalendar;
use RentalManager\Modules\Settings\Infrastructure\SettingsIssuer;
use RentalManager\Modules\Settings\Infrastructure\SettingsRules;
use RentalManager\Modules\Settings\Infrastructure\WpdbAccountSettings;
use RentalManager\Modules\Settings\Presentation\SettingsController;
use RentalManager\Kernel\Http\Route;

return new ModuleDefinition('Settings', static function (Container $root): void {
    $settings = static function (Container $scope): WpdbAccountSettings {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var Clock $clock */
        $clock = $scope->get(Clock::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        return new WpdbAccountSettings($connection, $context, $prefix->table('account_settings'), $clock);
    };
    $root->factory(AccountSettingsInitializer::class, $settings, Lifetime::Scoped);
    $root->factory(SettingsStore::class, $settings, Lifetime::Scoped);
    $root->set(AccountRules::class, SettingsRules::class, Lifetime::Scoped);
    $root->set(AccountToday::class, SettingsCalendar::class, Lifetime::Scoped);
    $root->set(DocumentIssuer::class, SettingsIssuer::class, Lifetime::Scoped);
    $root->set(GetSettings::class, GetSettings::class, Lifetime::Scoped);
    $root->set(UpdateSettings::class, UpdateSettings::class, Lifetime::Scoped);
    $root->set(SettingsController::class, SettingsController::class, Lifetime::Scoped);
    $root->factory(AccountLocales::class, static function (Container $c): AccountLocales {
        /** @var Connection $connection */
        $connection = $c->get(Connection::class);
        /** @var TablePrefix $prefix */
        $prefix = $c->get(TablePrefix::class);
        return new WpdbAccountLocales($connection, $prefix->table('account_settings'));
    });
}, routes: [
    new Route('GET', '/settings', SettingsController::class, 'show', 'account.settings.manage'),
    new Route('PUT', '/settings', SettingsController::class, 'update', 'account.settings.manage'),
]);
