<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

/** A renter as Billing needs to know them: who pays, and the name a receipt shows. */
final class Payer
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly string $fullName
    ) {
    }
}
