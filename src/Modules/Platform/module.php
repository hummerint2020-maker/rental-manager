<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Outbox\DueEvents;
use RentalManager\Modules\Platform\Infrastructure\CrossAccount\DueOutboxEvents;

return new ModuleDefinition('Platform', static function (Container $root): void {
    $root->set(DueEvents::class, DueOutboxEvents::class);
});
