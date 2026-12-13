<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

final class MembershipRef
{
    public function __construct(public readonly int $id, public readonly string $publicId)
    {
    }
}
