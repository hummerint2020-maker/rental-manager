<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support\Http;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;

final class PublicProbeController extends BaseController
{
    public function ping(Request $request): Response
    {
        return $this->ok(['pong' => true, 'request_id' => $request->requestId]);
    }
}
