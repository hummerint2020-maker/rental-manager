<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Ledger;

use DateTimeImmutable;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\TransactionDirection;
use RentalManager\Modules\Billing\Domain\TransactionKind;
use RentalManager\Modules\Billing\Domain\TransactionStatus;

/**
 * Money that moved in or out for a renter (DOMAIN §10). The amounts it paid towards charges live in the ledger's
 * allocations; this object only knows whether it still counts and whether it can carry allocations at all.
 */
final class Transaction
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly TransactionKind $kind,
        public readonly TransactionDirection $direction,
        private TransactionStatus $status,
        public readonly int $renterId,
        public readonly ?int $contractId,
        public readonly Money $amount,
        public readonly LocalDate $receivedOn,
        public readonly ?string $method = null,
        public readonly ?string $reference = null,
        public readonly ?int $reversesTransactionId = null,
        public readonly ?DateTimeImmutable $createdAt = null
    ) {
    }

    public function status(): TransactionStatus
    {
        return $this->status;
    }

    public function posted(): bool
    {
        return $this->status === TransactionStatus::Posted;
    }

    /**
     * Whether the money can be put towards charges: incoming payments, opening deposits and credit, and deposit
     * applications. Refunds and reversals carry no allocations.
     */
    public function carriesAllocations(): bool
    {
        return $this->direction === TransactionDirection::In && in_array($this->kind, [
            TransactionKind::Payment,
            TransactionKind::OpeningDeposit,
            TransactionKind::OpeningCredit,
            TransactionKind::DepositApplication,
        ], true);
    }

    /**
     * Whether this pays a renter's credit back. A refund tied to a contract pays its deposit back instead (DOMAIN
     * §12), so it leaves credit alone.
     */
    public function refundsCredit(): bool
    {
        return $this->kind === TransactionKind::Refund && $this->contractId === null;
    }

    /** Whether this takes money out of a contract's deposit: a deposit application or a deposit refund. */
    public function drawsDeposit(): bool
    {
        return $this->kind === TransactionKind::DepositApplication
            || ($this->kind === TransactionKind::Refund && $this->contractId !== null);
    }

    /** Marks the transaction reversed; the ledger releases its allocations. */
    public function markReversed(): void
    {
        if (!$this->posted()) {
            throw new DomainRuleException('transaction_already_reversed', 'This transaction is already reversed.');
        }
        if ($this->kind === TransactionKind::Reversal) {
            throw new DomainRuleException('transaction_not_reversible', 'A reversal cannot itself be reversed.');
        }
        $this->status = TransactionStatus::Reversed;
    }
}
