<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Http\RateLimit;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Security\FieldCipher;
use RentalManager\Kernel\Security\FieldKeys;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Renters\Application\ArchiveRenter;
use RentalManager\Modules\Renters\Application\CreateRenter;
use RentalManager\Modules\Renters\Application\GetRenter;
use RentalManager\Modules\Renters\Application\InviteRenter;
use RentalManager\Modules\Renters\Application\ListRenters;
use RentalManager\Modules\Renters\Application\RenterAccess;
use RentalManager\Modules\Renters\Application\RenterSecrets;
use RentalManager\Modules\Renters\Application\RenterStore;
use RentalManager\Modules\Renters\Application\RevealRenterId;
use RentalManager\Modules\Renters\Application\UpdateRenter;
use RentalManager\Modules\Renters\Api\RenterRegistry;
use RentalManager\Modules\Renters\Infrastructure\RenterLookup;
use RentalManager\Modules\Renters\Infrastructure\SealedIdProbe;
use RentalManager\Modules\Renters\Infrastructure\WpdbRenters;
use RentalManager\Modules\Renters\Presentation\RentersController;

$id = '(?P<id>[^/]+)';

return new ModuleDefinition('Renters', static function (Container $root): void {
    // Only renters use field encryption so far; move this to the Kernel when a second module needs it.
    $root->factory(FieldCipher::class, static fn (): FieldCipher => FieldKeys::cipher());
    $root->factory(RenterStore::class, static function (Container $scope): RenterStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        return new WpdbRenters($connection, $context, $prefix->table('renters'), $ids);
    }, Lifetime::Scoped);
    $root->factory(RenterRegistry::class, static function (Container $scope): RenterRegistry {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        return new RenterLookup($connection, $context, $prefix->table('renters'));
    }, Lifetime::Scoped);
    $root->factory(SealedIdProbe::class, static function (Container $scope): SealedIdProbe {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        return new SealedIdProbe($connection, $context, $prefix->table('renters'));
    }, Lifetime::Scoped);
    foreach (
        [RenterSecrets::class, RenterAccess::class, ListRenters::class, GetRenter::class, CreateRenter::class,
        UpdateRenter::class, ArchiveRenter::class, RevealRenterId::class, InviteRenter::class,
        RentersController::class] as $service
    ) {
        $root->set($service, $service, Lifetime::Scoped);
    }
}, routes: [
    new Route('GET', '/renters', RentersController::class, 'index', 'renters.view'),
    new Route('POST', '/renters', RentersController::class, 'store', 'renters.manage'),
    new Route('GET', '/renters/' . $id, RentersController::class, 'show', 'renters.view'),
    new Route('PATCH', '/renters/' . $id, RentersController::class, 'update', 'renters.manage'),
    new Route('POST', '/renters/' . $id . '/archive', RentersController::class, 'archive', 'renters.manage'),
    new Route('POST', '/renters/' . $id . '/restore', RentersController::class, 'restore', 'renters.manage'),
    new Route(
        'POST',
        '/renters/' . $id . '/reveal-id',
        RentersController::class,
        'revealId',
        'renters.sensitive.view',
        rateLimit: new RateLimit(20, 60)
    ),
    new Route('POST', '/renters/' . $id . '/invite', RentersController::class, 'invite', 'renters.manage'),
], restoreProbes: [['key' => 'renters.sealed_ids', 'service' => SealedIdProbe::class]]);
