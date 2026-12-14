<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

use DateTimeImmutable;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/**
 * A receipt for one incoming payment (DOMAIN §11). Its snapshot never changes; voiding is the only change a receipt
 * takes, and it happens once, when its payment is reversed.
 */
final class Receipt
{
    /** @param array<string, mixed> $snapshot */
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly int $transactionId,
        public readonly int $renterId,
        public readonly string $number,
        private ReceiptStatus $status,
        public readonly LocalDate $receivedOn,
        public readonly Money $amount,
        public readonly array $snapshot,
        public readonly DateTimeImmutable $issuedAt,
        private ?DateTimeImmutable $voidedAt = null,
        private ?int $voidedBy = null,
        private ?string $voidReason = null,
        public readonly ?int $replacesReceiptId = null
    ) {
    }

    public function status(): ReceiptStatus
    {
        return $this->status;
    }

    public function voidedAt(): ?DateTimeImmutable
    {
        return $this->voidedAt;
    }

    public function voidedBy(): ?int
    {
        return $this->voidedBy;
    }

    public function voidReason(): ?string
    {
        return $this->voidReason;
    }

    public function void(string $reason, ?int $userId, DateTimeImmutable $now): void
    {
        if ($this->status === ReceiptStatus::Voided) {
            throw new DomainRuleException('receipt_already_voided', 'This receipt is already voided.');
        }
        $this->status = ReceiptStatus::Voided;
        $this->voidedAt = $now;
        $this->voidedBy = $userId;
        $this->voidReason = $reason;
    }
}
