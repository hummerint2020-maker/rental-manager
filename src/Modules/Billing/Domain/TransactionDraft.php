<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

use InvalidArgumentException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/** A transaction about to be posted: everything but its ids and status. */
final class TransactionDraft
{
    public function __construct(
        public readonly TransactionKind $kind,
        public readonly TransactionDirection $direction,
        public readonly int $renterId,
        public readonly ?int $contractId,
        public readonly Money $amount,
        public readonly LocalDate $receivedOn
    ) {
        if ($amount->amount <= 0) {
            throw new InvalidArgumentException('A transaction amount must be positive.');
        }
        if ($renterId < 1 || ($contractId !== null && $contractId < 1)) {
            throw new InvalidArgumentException('Transaction links must be positive ids.');
        }
    }
}
