<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

use InvalidArgumentException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/** A transaction about to be posted: everything but its ids and status. */
final class TransactionDraft
{
    public const REFERENCE_MAX = 190;

    public function __construct(
        public readonly TransactionKind $kind,
        public readonly TransactionDirection $direction,
        public readonly int $renterId,
        public readonly ?int $contractId,
        public readonly Money $amount,
        public readonly LocalDate $receivedOn,
        public readonly ?PaymentMethod $method = null,
        public readonly ?string $reference = null,
        public readonly ?int $reversesTransactionId = null,
        public readonly ?int $sourceSubmissionId = null
    ) {
        if ($amount->amount <= 0) {
            throw new InvalidArgumentException('A transaction amount must be positive.');
        }
        if ($reference !== null && ($reference === '' || mb_strlen($reference) > self::REFERENCE_MAX)) {
            throw new InvalidArgumentException('A reference is 1 to 190 characters.');
        }
        if (
            $renterId < 1 || ($contractId !== null && $contractId < 1)
            || ($sourceSubmissionId !== null && $sourceSubmissionId < 1)
        ) {
            throw new InvalidArgumentException('Transaction links must be positive ids.');
        }
    }
}
