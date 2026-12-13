<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Platform\Application\DescribeMe;

final class MeController extends BaseController
{
    public function __construct(private readonly DescribeMe $describe)
    {
    }

    public function show(Request $request): Response
    {
        return $this->ok(($this->describe)($request->userId, $request->header('X-RM-Account')));
    }
}
