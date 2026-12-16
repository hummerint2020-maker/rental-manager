<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Notifications\Application\NotificationChannel;
use RentalManager\Modules\Notifications\Application\NotificationListener;
use RentalManager\Modules\Notifications\Application\Notifications;
use RentalManager\Modules\Notifications\Application\NotificationStore;
use RentalManager\Modules\Notifications\Domain\NotificationRules;
use RentalManager\Modules\Notifications\Infrastructure\WpdbNotifications;
use RentalManager\Modules\Notifications\Infrastructure\WpMailChannel;
use RentalManager\Modules\Notifications\Presentation\NotificationsController;

$view = 'notifications.view';

return new ModuleDefinition('Notifications', static function (Container $root): void {
    $root->factory(NotificationStore::class, static function (Container $scope): NotificationStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        return new WpdbNotifications(
            $connection,
            $context,
            $prefix->table('notifications'),
            $prefix->table('notification_preferences'),
            $ids
        );
    }, Lifetime::Scoped);
    $root->set(NotificationChannel::class, WpMailChannel::class);
    foreach ([NotificationListener::class, Notifications::class, NotificationsController::class] as $service) {
        $root->set($service, $service, Lifetime::Scoped);
    }
}, routes: [
    new Route('GET', '/notifications', NotificationsController::class, 'index', $view),
    new Route('GET', '/notifications/unread-count', NotificationsController::class, 'unread', $view),
    new Route('POST', '/notifications/read-all', NotificationsController::class, 'readAll', $view),
    new Route('POST', '/notifications/(?P<id>[^/]+)/read', NotificationsController::class, 'read', $view),
    new Route('GET', '/notifications/preferences', NotificationsController::class, 'preferences', $view),
    new Route('PUT', '/notifications/preferences', NotificationsController::class, 'savePreferences', $view),
], listeners: array_map(
    static fn (string $event): array => ['event' => $event, 'service' => NotificationListener::class],
    array_keys(NotificationRules::all())
));
