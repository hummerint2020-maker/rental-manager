<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Ledger\Allocation;
use RentalManager\Modules\Billing\Domain\Ledger\AllocationLine;
use RentalManager\Modules\Billing\Domain\Ledger\Transaction;
use RentalManager\Modules\Billing\Domain\Party;
use RentalManager\Modules\Billing\Domain\PaymentMethod;
use RentalManager\Modules\Billing\Domain\Receipt;
use RentalManager\Modules\Billing\Domain\TransactionDirection;
use RentalManager\Modules\Billing\Domain\TransactionDraft;
use RentalManager\Modules\Billing\Domain\TransactionKind;

/**
 * The core of taking money from a renter (DOMAIN §9, §10), shared by the owner's manual payment and, later, the
 * approval of a renter's submission: post the payment, lock the renter's charges, allocate it (the given split, or
 * FIFO by due date), leave the rest as credit and issue the receipt. Runs inside the caller's unit of work.
 */
final class PaymentPosting
{
    public function __construct(
        private readonly Ledgers $ledgers,
        private readonly ReceiptIssuer $receipts,
        private readonly AuditLog $audit,
        private readonly EventRecorder $events,
        private readonly EventScopes $scopes
    ) {
    }

    /**
     * @param list<array{charge: int, amount: Money}>|null $split null for FIFO
     * @return array{Transaction, list<Allocation>, Money, Receipt} the payment, its allocations, what stayed as
     *     credit and its receipt
     */
    public function post(
        Party $renter,
        Money $amount,
        LocalDate $receivedOn,
        PaymentMethod $method,
        ?string $reference,
        ?array $split,
        ?Receipt $replaces = null,
        ?int $sourceSubmissionId = null
    ): array {
        $ledger = $this->ledgers->open(
            [],
            $split === null ? [] : array_map(static fn (array $line): int => $line['charge'], $split),
            $renter->id
        );
        $payment = $this->ledgers->post($ledger, new TransactionDraft(
            TransactionKind::Payment,
            TransactionDirection::In,
            $renter->id,
            null,
            $amount,
            $receivedOn,
            $method,
            $reference,
            null,
            $sourceSubmissionId
        ));
        $lines = $split === null
            ? $ledger->fifo($payment->id)
            : array_map(static fn (array $line): AllocationLine => new AllocationLine(
                $line['charge'],
                $line['amount']
            ), $split);
        $allocations = $ledger->allocateAll($payment->id, $lines);
        $this->ledgers->store($ledger);
        $credit = $ledger->unallocated($payment->id);
        $this->audit->record('payment.recorded', 'transaction', $payment->id, [], [
            'renter_id' => $renter->id,
            'amount' => $amount->amount,
            'currency' => $amount->currency,
            'received_on' => $receivedOn->value,
            'method' => $method->value,
            'allocations' => count($allocations),
            'credit' => $credit->amount,
        ]);
        $charges = [];
        foreach ($allocations as $allocation) {
            $charges[$allocation->chargeId] = $ledger->charge($allocation->chargeId);
        }
        $this->events->record('payment.recorded', [
            'transaction_id' => $payment->publicId,
            'renter_id' => $renter->publicId,
            'amount' => $amount->amount,
            'currency' => $amount->currency,
        ] + $this->scopes->ofCharges(array_values($charges)));
        $receipt = $this->receipts->issue($payment, $renter, $allocations, $charges, $replaces);
        return [$payment, $allocations, $credit, $receipt];
    }
}
