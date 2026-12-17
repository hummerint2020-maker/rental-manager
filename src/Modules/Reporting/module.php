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
use RentalManager\Modules\Reporting\Application\ReportFiles;
use RentalManager\Modules\Reporting\Application\ReportPdfRenderer;
use RentalManager\Modules\Reporting\Application\Reports;
use RentalManager\Modules\Reporting\Application\ReportSource;
use RentalManager\Modules\Reporting\Application\UnitStatement;
use RentalManager\Modules\Reporting\Application\UnitStatementSource;
use RentalManager\Modules\Reporting\Infrastructure\WpdbAccountExportSource;
use RentalManager\Modules\Reporting\Infrastructure\MpdfReports;
use RentalManager\Modules\Reporting\Infrastructure\WpdbDashboard;
use RentalManager\Modules\Reporting\Infrastructure\WpdbReports;
use RentalManager\Modules\Reporting\Infrastructure\WpdbUnitStatement;
use RentalManager\Modules\Reporting\Presentation\DashboardController;
use RentalManager\Modules\Reporting\Presentation\ReportsController;

return new ModuleDefinition(
    'Reporting',
    static function (Container $root): void {
        $root->set(AccountExportSource::class, WpdbAccountExportSource::class, Lifetime::Scoped);
        $root->set(DashboardSource::class, WpdbDashboard::class, Lifetime::Scoped);
        $root->set(Dashboard::class, Dashboard::class, Lifetime::Scoped);
        $root->set(DashboardController::class, DashboardController::class, Lifetime::Scoped);
        $root->set(ReportSource::class, WpdbReports::class, Lifetime::Scoped);
        $root->set(ReportPdfRenderer::class, MpdfReports::class, Lifetime::Scoped);
        $root->set(Reports::class, Reports::class, Lifetime::Scoped);
        $root->set(ReportFiles::class, ReportFiles::class, Lifetime::Scoped);
        $root->set(UnitStatementSource::class, WpdbUnitStatement::class, Lifetime::Scoped);
        $root->set(UnitStatement::class, UnitStatement::class, Lifetime::Scoped);
        $root->set(ReportsController::class, ReportsController::class, Lifetime::Scoped);
    },
    routes: [
        new Route('GET', '/dashboard', DashboardController::class, 'show', 'reports.view'),
        new Route('GET', '/reports/overdue', ReportsController::class, 'overdue', 'reports.view'),
        new Route('GET', '/reports/overdue/csv', ReportsController::class, 'overdueCsv', 'reports.view'),
        new Route('GET', '/reports/overdue/pdf', ReportsController::class, 'overduePdf', 'reports.view'),
        new Route('GET', '/reports/income', ReportsController::class, 'income', 'reports.view'),
        new Route('GET', '/reports/income/csv', ReportsController::class, 'incomeCsv', 'reports.view'),
        new Route('GET', '/reports/income/pdf', ReportsController::class, 'incomePdf', 'reports.view'),
        new Route('GET', '/reports/receipts', ReportsController::class, 'receipts', 'reports.view'),
        new Route('GET', '/reports/receipts/csv', ReportsController::class, 'receiptsCsv', 'reports.view'),
        new Route('GET', '/reports/receipts/pdf', ReportsController::class, 'receiptsPdf', 'reports.view'),
        new Route('GET', '/reports/deposits', ReportsController::class, 'deposits', 'reports.view'),
        new Route('GET', '/reports/deposits/csv', ReportsController::class, 'depositsCsv', 'reports.view'),
        new Route('GET', '/reports/deposits/pdf', ReportsController::class, 'depositsPdf', 'reports.view'),
        new Route('GET', '/units/(?P<id>[^/]+)/statement', ReportsController::class, 'unit', 'reports.view'),
        new Route('GET', '/units/(?P<id>[^/]+)/statement/csv', ReportsController::class, 'unitCsv', 'reports.view'),
        new Route('GET', '/units/(?P<id>[^/]+)/statement/pdf', ReportsController::class, 'unitPdf', 'reports.view'),
    ],
);
