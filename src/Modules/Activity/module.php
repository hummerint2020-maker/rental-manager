<?php

declare(strict_types=1);

namespace RentalManager\Modules\Activity;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Activity\Application\Activity;
use RentalManager\Modules\Activity\Application\ActivityProjector;
use RentalManager\Modules\Activity\Application\ActivityRebuild;
use RentalManager\Modules\Activity\Application\ActivityStore;
use RentalManager\Modules\Activity\Domain\ActivityRules;
use RentalManager\Modules\Activity\Infrastructure\RebuildCommand;
use RentalManager\Modules\Activity\Infrastructure\WpdbActivity;
use RentalManager\Modules\Activity\Presentation\ActivityController;

return new ModuleDefinition('Activity', static function (Container $root): void {
    $root->factory(ActivityStore::class, static function (Container $scope): ActivityStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var Clock $clock */
        $clock = $scope->get(Clock::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        return new WpdbActivity($connection, $context, $clock, $prefix->table('activity'));
    }, Lifetime::Scoped);
    $services = [ActivityProjector::class, ActivityRebuild::class, Activity::class, ActivityController::class];
    foreach ($services as $service) {
        $root->set($service, $service, Lifetime::Scoped);
    }
}, routes: [
    new Route('GET', '/activity', ActivityController::class, 'index', 'activity.view'),
], listeners: array_map(
    static fn (string $event): array => ['event' => $event, 'service' => ActivityProjector::class],
    array_keys(ActivityRules::all())
), hooks: static function (Container $root): void {
    RebuildCommand::register($root);
});
