<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Application;

final class GetUnit
{
    public function __construct(private readonly UnitAccess $access)
    {
    }

    /** @return array<string, mixed> */
    public function __invoke(string $publicId): array
    {
        return $this->access->view($this->access->load($publicId));
    }
}
