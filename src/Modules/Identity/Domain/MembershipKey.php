<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Domain;

final class MembershipKey
{
    public function __construct(public readonly int $id, public readonly string $publicId)
    {
    }
}
