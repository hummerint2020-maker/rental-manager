<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Reporting\Application\Dashboard;

/** The owner's and manager's landing page in one aggregated call (PLAN T10.1). */
final class DashboardController extends BaseController
{
    public function __construct(private readonly Dashboard $dashboard)
    {
    }

    public function show(Request $request): Response
    {
        return $this->ok($this->dashboard->show());
    }
}
