<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Receipt;
use RentalManager\Modules\Billing\Domain\ReceiptFilter;
use RentalManager\Modules\Billing\Domain\ReceiptStatus;

/** The receipt register and one receipt (PLAN T5.3). A renter sees only their own; anything else answers 404. */
final class ReceiptReads
{
    public function __construct(
        private readonly ReceiptStore $receipts,
        private readonly Parties $parties,
        private readonly AccountContext $context,
        private readonly ReceiptVerifications $verifications
    ) {
    }

    /** @return list<string> */
    public static function statuses(): array
    {
        return array_map(static fn (ReceiptStatus $status): string => $status->value, ReceiptStatus::cases());
    }

    /** @return array{list<array<string, mixed>>, int} */
    public function search(
        ?string $renterId,
        ?string $status,
        ?LocalDate $from,
        ?LocalDate $to,
        ?string $number,
        int $offset,
        int $limit
    ): array {
        $renter = $this->context->role === 'renter' ? ($this->context->renterId ?? 0) : null;
        if ($renterId !== null) {
            $found = $this->parties->find($renterId);
            if ($found === null || ($renter !== null && $renter !== $found->id)) {
                return [[], 0];
            }
            $renter = $found->id;
        }
        [$receipts, $total] = $this->receipts->search(
            new ReceiptFilter($renter, $status === null ? null : ReceiptStatus::from($status), $from, $to, $number),
            $offset,
            $limit
        );
        return [array_map(static fn (Receipt $receipt): array => self::summary($receipt), $receipts), $total];
    }

    /** @return array<string, mixed> */
    public function receipt(string $publicId): array
    {
        $receipt = $this->visible($publicId);
        $replacement = $receipt->status() === ReceiptStatus::Voided ? $this->receipts->replacing($receipt->id) : null;
        return self::summary($receipt) + [
            'void_reason' => $receipt->voidReason(),
            'replaced_by' => $replacement === null ? null : [
                'id' => $replacement->publicId,
                'number' => $replacement->number,
            ],
            'snapshot' => $receipt->snapshot,
            'verify_url' => $this->verifications->link($receipt),
        ];
    }

    /** A receipt of this account that the caller may see; a renter only sees their own. Anything else is a 404. */
    public function visible(string $publicId): Receipt
    {
        $receipt = $this->receipts->find($publicId);
        if (
            $receipt === null
            || ($this->context->role === 'renter' && ($this->context->renterId ?? 0) !== $receipt->renterId)
        ) {
            throw new NotFound('not_found', 'Receipt not found.');
        }
        return $receipt;
    }

    /** @return array<string, mixed> */
    private static function summary(Receipt $receipt): array
    {
        /** @var array{renter?: array{id?: string, name?: string}, payment?: array{id?: string}} $snapshot */
        $snapshot = $receipt->snapshot;
        return [
            'id' => $receipt->publicId,
            'number' => $receipt->number,
            'status' => $receipt->status()->value,
            'renter' => ['id' => $snapshot['renter']['id'] ?? null, 'name' => $snapshot['renter']['name'] ?? null],
            'payment_id' => $snapshot['payment']['id'] ?? null,
            'received_on' => $receipt->receivedOn->value,
            'amount' => ['amount' => $receipt->amount->amount, 'currency' => $receipt->amount->currency],
            'issued_at' => $receipt->issuedAt->format('Y-m-d\TH:i:s\Z'),
            'voided_at' => $receipt->voidedAt()?->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
