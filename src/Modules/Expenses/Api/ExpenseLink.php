<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Api;

use RentalManager\Kernel\Money\Money;

/** The expense a resolved maintenance request created: what it cost and who pays it. */
final class ExpenseLink
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly Money $amount,
        public readonly string $responsibility
    ) {
    }
}
