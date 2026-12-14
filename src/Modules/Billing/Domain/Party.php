<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

/** A renter of the current account, as payments and receipts name them. */
final class Party
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly string $name
    ) {
    }
}
