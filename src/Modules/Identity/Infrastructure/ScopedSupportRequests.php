<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Modules\Identity\Api\SupportRequests;
use RentalManager\Modules\Identity\Application\ListSupportGrants;
use RentalManager\Modules\Identity\Application\RequestSupport;

/** SupportRequests for the account scope it is resolved in. */
final class ScopedSupportRequests implements SupportRequests
{
    public function __construct(private readonly RequestSupport $request, private readonly ListSupportGrants $list)
    {
    }

    public function request(string $scope, int $hours, string $reason): string
    {
        return ($this->request)($scope, $hours, $reason)->publicId;
    }

    public function grants(): array
    {
        return ($this->list)();
    }
}
