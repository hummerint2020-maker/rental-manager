<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Deposit;

use DateTimeImmutable;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\PaymentMethod;

/**
 * How one contract's deposit is settled (DOMAIN §12). Staff edit a draft; finalizing fixes the held amount, the
 * lines, the refund and the shortfall, and the settlement never changes again. A correction reverses it.
 */
final class DepositSettlement
{
    public const REFERENCE_MAX = 190;
    public const NOTE_MAX = 1000;
    public const REASON_MAX = 500;
    public const LINES_MAX = 50;

    /** @param list<SettlementLine> $lines */
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly int $contractId,
        public readonly int $renterId,
        private SettlementStatus $status,
        public readonly string $currency,
        private ?LocalDate $settledOn,
        private ?PaymentMethod $refundMethod,
        private ?string $refundReference,
        private ?string $note,
        private array $lines,
        private ?Money $held = null,
        private ?Money $refund = null,
        private ?Money $shortfall = null,
        private ?int $refundTransactionId = null,
        private ?int $finalizedBy = null,
        private ?DateTimeImmutable $finalizedAt = null,
        private ?int $reversedBy = null,
        private ?DateTimeImmutable $reversedAt = null,
        private ?string $reverseReason = null,
        public readonly ?DateTimeImmutable $createdAt = null,
        private ?DateTimeImmutable $updatedAt = null
    ) {
    }

    public function status(): SettlementStatus
    {
        return $this->status;
    }

    public function settledOn(): ?LocalDate
    {
        return $this->settledOn;
    }

    public function refundMethod(): ?PaymentMethod
    {
        return $this->refundMethod;
    }

    public function refundReference(): ?string
    {
        return $this->refundReference;
    }

    public function note(): ?string
    {
        return $this->note;
    }

    /** @return list<SettlementLine> */
    public function lines(): array
    {
        return $this->lines;
    }

    public function held(): ?Money
    {
        return $this->held;
    }

    public function refund(): ?Money
    {
        return $this->refund;
    }

    public function shortfall(): ?Money
    {
        return $this->shortfall;
    }

    public function refundTransactionId(): ?int
    {
        return $this->refundTransactionId;
    }

    public function finalizedBy(): ?int
    {
        return $this->finalizedBy;
    }

    public function finalizedAt(): ?DateTimeImmutable
    {
        return $this->finalizedAt;
    }

    public function reversedBy(): ?int
    {
        return $this->reversedBy;
    }

    public function reversedAt(): ?DateTimeImmutable
    {
        return $this->reversedAt;
    }

    public function reverseReason(): ?string
    {
        return $this->reverseReason;
    }

    public function updatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** @return list<int> the deposit_application and refund transactions a finalized settlement posted */
    public function transactionIds(): array
    {
        $ids = [];
        foreach ($this->lines as $line) {
            if ($line->transactionId !== null) {
                $ids[] = $line->transactionId;
            }
        }
        if ($this->refundTransactionId !== null) {
            $ids[] = $this->refundTransactionId;
        }
        return $ids;
    }

    /** @param list<SettlementLine> $lines */
    public function edit(
        ?LocalDate $settledOn,
        ?PaymentMethod $refundMethod,
        ?string $refundReference,
        ?string $note,
        array $lines,
        DateTimeImmutable $now
    ): void {
        $this->assertDraft();
        $this->settledOn = $settledOn;
        $this->refundMethod = $refundMethod;
        $this->refundReference = $refundReference;
        $this->note = $note;
        $this->lines = array_values($lines);
        $this->updatedAt = $now;
    }

    /** @param list<SettlementLine> $lines the lines with what was owed on each and the transactions posted */
    public function finalize(
        Money $held,
        array $lines,
        Money $refund,
        Money $shortfall,
        ?int $refundTransactionId,
        ?int $by,
        DateTimeImmutable $now
    ): void {
        $this->assertDraft();
        $this->status = SettlementStatus::Finalized;
        $this->held = $held;
        $this->lines = array_values($lines);
        $this->refund = $refund;
        $this->shortfall = $shortfall;
        $this->refundTransactionId = $refundTransactionId;
        $this->finalizedBy = $by;
        $this->finalizedAt = $now;
        $this->updatedAt = $now;
    }

    public function reverse(string $reason, ?int $by, DateTimeImmutable $now): void
    {
        if ($this->status !== SettlementStatus::Finalized) {
            throw new Conflict('settlement_not_finalized', 'Only a finalized deposit settlement can be reversed.');
        }
        $this->status = SettlementStatus::Reversed;
        $this->reverseReason = $reason;
        $this->reversedBy = $by;
        $this->reversedAt = $now;
        $this->updatedAt = $now;
    }

    private function assertDraft(): void
    {
        if ($this->status !== SettlementStatus::Draft) {
            throw new Conflict('settlement_not_draft', 'A finalized deposit settlement cannot change.');
        }
    }
}
