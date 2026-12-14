<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Modules\Leasing\Api\Query\RenterContracts;
use RentalManager\Modules\Leasing\Api\Query\UnitOccupancy;
use RentalManager\Modules\Leasing\Infrastructure\NoContractsYet;

return new ModuleDefinition('Leasing', static function (Container $root): void {
    $root->set(UnitOccupancy::class, NoContractsYet::class, Lifetime::Scoped);
    $root->set(RenterContracts::class, NoContractsYet::class, Lifetime::Scoped);
});
