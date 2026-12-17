<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Export\AccountExportSource;
use RentalManager\Kernel\Http\Route;
use RentalManager\Modules\Reporting\Application\Dashboard;
use RentalManager\Modules\Reporting\Application\DashboardSource;
use RentalManager\Modules\Reporting\Infrastructure\WpdbAccountExportSource;
use RentalManager\Modules\Reporting\Infrastructure\WpdbDashboard;
use RentalManager\Modules\Reporting\Presentation\DashboardController;

return new ModuleDefinition(
    'Reporting',
    static function (Container $root): void {
        $root->set(AccountExportSource::class, WpdbAccountExportSource::class, Lifetime::Scoped);
        $root->set(DashboardSource::class, WpdbDashboard::class, Lifetime::Scoped);
        $root->set(Dashboard::class, Dashboard::class, Lifetime::Scoped);
        $root->set(DashboardController::class, DashboardController::class, Lifetime::Scoped);
    },
    routes: [
        new Route('GET', '/dashboard', DashboardController::class, 'show', 'reports.view'),
    ],
);
