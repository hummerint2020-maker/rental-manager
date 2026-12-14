<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

use DateTimeImmutable;

/** A new renter invitation; the plain token is returned once and never stored. */
final class RenterInvite
{
    public function __construct(
        public readonly string $publicId,
        public readonly string $token,
        public readonly DateTimeImmutable $expiresAt
    ) {
    }
}
