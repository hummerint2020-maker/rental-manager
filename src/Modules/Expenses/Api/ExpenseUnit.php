<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Api;

/** A unit of the current account, as a maintenance request names it. */
final class ExpenseUnit
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly string $name,
        public readonly bool $archived
    ) {
    }
}
