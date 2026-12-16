<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\Ledger\Allocation;
use RentalManager\Modules\Billing\Domain\Ledger\Ledger;
use RentalManager\Modules\Billing\Domain\Ledger\Transaction;
use RentalManager\Modules\Billing\Domain\TransactionKind;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * What the API shows of charges, payments and credit (PLAN T5.2). A renter sees only their own; anything else
 * answers 404, as another account's data does.
 */
final class BillingReads
{
    public function __construct(
        private readonly TransactionStore $transactions,
        private readonly ChargeStore $charges,
        private readonly ReceiptStore $receipts,
        private readonly Parties $parties,
        private readonly AccountContext $context,
        private readonly AccountRules $rules,
        private readonly Clock $clock
    ) {
    }

    /**
     * @param list<string> $statuses
     * @return array{list<array<string, mixed>>, int}
     */
    public function charges(?string $renterId, array $statuses, int $offset, int $limit): array
    {
        $renter = $this->scopedRenter();
        if ($renterId !== null) {
            $renter = $this->visibleRenter($renterId, false);
            if ($renter === null) {
                return [[], 0];
            }
        }
        [$charges, $total] = $this->charges->search($renter, null, $statuses, $offset, $limit);
        $today = $this->today();
        return [array_map(static fn (Charge $charge): array => ChargeView::of($charge, $today), $charges), $total];
    }

    /** @return array<string, mixed> */
    public function payment(string $publicId): array
    {
        $payment = $this->transactions->find($publicId);
        if (
            $payment === null || $payment->kind !== TransactionKind::Payment
            || ($this->scopedRenter() !== null && $this->scopedRenter() !== $payment->renterId)
        ) {
            throw new NotFound('not_found', 'Payment not found.');
        }
        $renter = $this->parties->byId($payment->renterId);
        $allocations = $this->transactions->allocationsOf($payment->id);
        $charges = [];
        foreach ($this->charges->byIds(array_map(static fn (Allocation $a): int => $a->chargeId, $allocations)) as $c) {
            $charges[$c->id] = $c;
        }
        $allocated = new Money(0, $payment->amount->currency);
        $lines = [];
        foreach ($allocations as $allocation) {
            $charge = $charges[$allocation->chargeId] ?? null;
            if (!$allocation->released()) {
                $allocated = $allocated->add($allocation->amount);
            }
            $lines[] = [
                'charge' => $charge === null ? null : [
                    'id' => $charge->publicId,
                    'type' => $charge->type->value,
                    'period_start' => $charge->periodStart?->value,
                    'period_end' => $charge->periodEnd()?->value,
                    'due_date' => $charge->dueDate->value,
                    'description' => $charge->description,
                ],
                'amount' => self::money($allocation->amount),
                'reversed' => $allocation->released(),
            ];
        }
        return [
            'id' => $payment->publicId,
            'status' => $payment->status()->value,
            'renter' => $renter === null ? null : ['id' => $renter->publicId, 'name' => $renter->name],
            'amount' => self::money($payment->amount),
            'received_on' => $payment->receivedOn->value,
            'method' => $payment->method,
            'reference' => $payment->reference,
            'allocated' => self::money($allocated),
            'unallocated' => self::money($payment->posted() ? $payment->amount->sub($allocated) : new Money(
                0,
                $payment->amount->currency
            )),
            'allocations' => $lines,
            'receipt' => ($receipt = $this->receipts->byTransaction($payment->id)) === null ? null : [
                'id' => $receipt->publicId,
                'number' => $receipt->number,
                'status' => $receipt->status()->value,
            ],
            'created_at' => $payment->createdAt?->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    /** @return array<string, mixed> */
    public function credit(string $renterId): array
    {
        $renter = $this->visibleRenter($renterId, true);
        /** @var int $renter */
        $transactions = $this->transactions->ofRenter($renter);
        $ids = array_map(static fn (Transaction $transaction): int => $transaction->id, $transactions);
        $ledger = new Ledger($transactions, [], $this->transactions->liveAllocations($ids, []), [$renter]);
        return ['credit' => self::money($ledger->credit($renter, $this->rules->current()->currency))];
    }

    /** @return array<string, mixed> one charge, staff only (the routes that call it need payments.approve) */
    public function charge(string $publicId): array
    {
        $charge = $this->charges->find($publicId) ?? throw new NotFound('not_found', 'Charge not found.');
        return ChargeView::of($charge, $this->today());
    }

    /** @return array<string, mixed> */
    public function refund(string $publicId): array
    {
        $refund = $this->transactions->find($publicId);
        if (
            $refund === null || $refund->kind !== TransactionKind::Refund
            || ($this->scopedRenter() !== null && $this->scopedRenter() !== $refund->renterId)
        ) {
            throw new NotFound('not_found', 'Refund not found.');
        }
        $renter = $this->parties->byId($refund->renterId);
        return [
            'id' => $refund->publicId,
            'status' => $refund->status()->value,
            'renter' => $renter === null ? null : ['id' => $renter->publicId, 'name' => $renter->name],
            'amount' => self::money($refund->amount),
            'paid_on' => $refund->receivedOn->value,
            'method' => $refund->method,
            'reference' => $refund->reference,
            'created_at' => $refund->createdAt?->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    /** @return array{amount: int, currency: string} */
    public static function money(Money $money): array
    {
        return ['amount' => $money->amount, 'currency' => $money->currency];
    }

    private function visibleRenter(string $publicId, bool $orFail): ?int
    {
        $renter = $this->parties->find($publicId);
        $scoped = $this->scopedRenter();
        if ($renter === null || ($scoped !== null && $scoped !== $renter->id)) {
            if ($orFail) {
                throw new NotFound('not_found', 'Renter not found.');
            }
            return null;
        }
        return $renter->id;
    }

    /** The renter a renter user is limited to; null for staff. */
    private function scopedRenter(): ?int
    {
        if ($this->context->role !== 'renter') {
            return null;
        }
        return $this->context->renterId ?? 0;
    }

    private function today(): LocalDate
    {
        return $this->clock->today(new DateTimeZone($this->rules->current()->timezone));
    }
}
