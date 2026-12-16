<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

use DateTimeImmutable;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/**
 * A renter's claim that they paid (DOMAIN §9). It is not money. The renter may change it only after staff asked
 * for a clarification, which sends it back to `pending`, and may withdraw it until staff decide.
 */
final class Submission
{
    public const REFERENCE_MAX = 190;
    public const NOTE_MAX = 1000;

    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly int $renterId,
        private SubmissionStatus $status,
        private Money $amount,
        private LocalDate $paidOn,
        private PaymentMethod $method,
        private ?string $reference,
        private ?string $note,
        public readonly ?int $transactionId,
        public readonly ?int $decidedBy,
        public readonly ?DateTimeImmutable $decidedAt,
        public readonly ?int $createdBy,
        public readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt
    ) {
    }

    public function status(): SubmissionStatus
    {
        return $this->status;
    }

    public function amount(): Money
    {
        return $this->amount;
    }

    public function paidOn(): LocalDate
    {
        return $this->paidOn;
    }

    public function method(): PaymentMethod
    {
        return $this->method;
    }

    public function reference(): ?string
    {
        return $this->reference;
    }

    public function note(): ?string
    {
        return $this->note;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** @return array<string, mixed> the claim as events record it */
    public function snapshot(): array
    {
        return [
            'claimed_amount' => $this->amount->amount,
            'currency' => $this->amount->currency,
            'paid_on' => $this->paidOn->value,
            'method' => $this->method->value,
            'reference' => $this->reference,
            'note' => $this->note,
        ];
    }

    /**
     * Applies the renter's corrections and sends the submission back to staff. Returns each changed field as
     * [before, after]; the status change is always among them.
     *
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public function resubmit(
        Money $amount,
        LocalDate $paidOn,
        PaymentMethod $method,
        ?string $reference,
        ?string $note,
        DateTimeImmutable $now
    ): array {
        $this->assertEditable();
        $before = $this->snapshot();
        $this->amount = $amount;
        $this->paidOn = $paidOn;
        $this->method = $method;
        $this->reference = $reference;
        $this->note = $note;
        $after = $this->snapshot();
        $changes = ['status' => [$this->status->value, SubmissionStatus::Pending->value]];
        foreach ($after as $field => $value) {
            if ($before[$field] !== $value) {
                $changes[$field] = [$before[$field], $value];
            }
        }
        $this->status = SubmissionStatus::Pending;
        $this->updatedAt = $now;
        return $changes;
    }

    /** Only a submission staff asked to clarify can be changed (409 `submission_not_editable` otherwise). */
    public function assertEditable(): void
    {
        if ($this->status !== SubmissionStatus::ClarificationRequested) {
            throw new Conflict(
                'submission_not_editable',
                'Only a submission staff asked to clarify can be changed.',
                ['status' => $this->status->value]
            );
        }
    }

    public function withdraw(DateTimeImmutable $now): void
    {
        if (!$this->status->open()) {
            throw new Conflict(
                'submission_not_withdrawable',
                'Staff already decided on this submission.',
                ['status' => $this->status->value]
            );
        }
        $this->status = SubmissionStatus::Withdrawn;
        $this->updatedAt = $now;
    }
}
