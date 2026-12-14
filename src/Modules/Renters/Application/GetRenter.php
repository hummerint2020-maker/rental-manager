<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Application;

final class GetRenter
{
    public function __construct(private readonly RenterAccess $access)
    {
    }

    /** @return array<string, mixed> */
    public function __invoke(string $publicId): array
    {
        return $this->access->view($this->access->load($publicId));
    }
}
