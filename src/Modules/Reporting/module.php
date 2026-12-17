<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Export\AccountExportSource;
use RentalManager\Modules\Reporting\Infrastructure\WpdbAccountExportSource;

return new ModuleDefinition('Reporting', static function (Container $root): void {
    $root->set(AccountExportSource::class, WpdbAccountExportSource::class, Lifetime::Scoped);
});
