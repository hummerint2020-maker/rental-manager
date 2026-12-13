<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Domain;

final class UserProfile
{
    public function __construct(public readonly string $displayName, public readonly string $email)
    {
    }
}
