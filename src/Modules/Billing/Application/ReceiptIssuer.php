<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Paper\AccountLogos;
use RentalManager\Kernel\Sequences\Sequences;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\Ledger\Allocation;
use RentalManager\Modules\Billing\Domain\Ledger\Transaction;
use RentalManager\Modules\Billing\Domain\Party;
use RentalManager\Modules\Billing\Domain\Receipt;
use RentalManager\Modules\Billing\Domain\TransactionKind;
use RentalManager\Modules\Settings\Api\AccountRules;
use RentalManager\Modules\Settings\Api\DocumentIssuer;

/**
 * Issues the receipt of an incoming payment inside the payment's unit of work (DOMAIN §11, PLAN T5.3): the next
 * number of the account's yearly sequence, and a snapshot of everything the receipt prints, so later changes to the
 * renter, unit or settings never alter it. A rollback takes the number back with it, so numbers have no gaps.
 */
final class ReceiptIssuer
{
    public const SNAPSHOT_VERSION = 1;

    public function __construct(
        private readonly ReceiptStore $receipts,
        private readonly Sequences $sequences,
        private readonly DocumentIssuer $issuer,
        private readonly AccountRules $rules,
        private readonly Parties $parties,
        private readonly StaffNames $staff,
        private readonly AccountContext $context,
        private readonly AuditLog $audit,
        private readonly EventRecorder $events,
        private readonly Clock $clock,
        private readonly AccountLogos $logos
    ) {
    }

    /**
     * @param list<Allocation> $allocations the payment's live allocations
     * @param array<int, Charge> $charges by id, holding every charge the allocations name
     */
    public function issue(
        Transaction $payment,
        Party $renter,
        array $allocations,
        array $charges,
        ?Receipt $replaces = null
    ): Receipt {
        if ($payment->kind !== TransactionKind::Payment || !$payment->posted()) {
            throw new LogicException('Only a posted payment gets a receipt.');
        }
        if ($this->receipts->byTransaction($payment->id) !== null) {
            throw new LogicException('Payment ' . $payment->id . ' already has a receipt.');
        }
        $now = $this->clock->now();
        $zone = new DateTimeZone($this->rules->current()->timezone);
        $year = (int) $now->setTimezone($zone)->format('Y');
        $number = $this->issuer->receiptPrefix() . $year . '-'
            . str_pad((string) $this->sequences->next('receipt', $year), 6, '0', STR_PAD_LEFT);
        $snapshot = $this->snapshot($number, $payment, $renter, $allocations, $charges, $now, $zone, $replaces);
        $receipt = $this->receipts->add(
            $payment->id,
            $renter->id,
            $number,
            $payment->receivedOn,
            $payment->amount,
            $snapshot,
            $now,
            $replaces?->id
        );
        $this->audit->record('receipt.issued', 'receipt', $receipt->id, [], [
            'transaction_id' => $payment->id,
            'number' => $number,
        ]);
        $this->events->record('receipt.issued', [
            'receipt_id' => $receipt->publicId,
            'transaction_id' => $payment->publicId,
            'renter_id' => $renter->publicId,
            'number' => $number,
        ]);
        return $receipt;
    }

    /**
     * @param list<Allocation> $allocations
     * @param array<int, Charge> $charges
     * @return array<string, mixed>
     */
    private function snapshot(
        string $number,
        Transaction $payment,
        Party $renter,
        array $allocations,
        array $charges,
        DateTimeImmutable $now,
        DateTimeZone $zone,
        ?Receipt $replaces
    ): array {
        $contractIds = [];
        foreach ($allocations as $allocation) {
            $contractId = self::charge($charges, $allocation->chargeId)->contractId;
            if ($contractId !== null) {
                $contractIds[] = $contractId;
            }
        }
        $tenancies = $this->parties->tenancies(array_values(array_unique($contractIds)));
        $lines = [];
        $allocated = 0;
        foreach ($allocations as $allocation) {
            $charge = self::charge($charges, $allocation->chargeId);
            $tenancy = $charge->contractId === null ? null : ($tenancies[$charge->contractId] ?? null);
            $allocated += $allocation->amount->amount;
            $lines[] = [
                'charge_id' => $charge->publicId,
                'type' => $charge->type->value,
                'description' => $charge->description,
                'period_start' => $charge->periodStart?->value,
                'period_end' => $charge->periodEnd()?->value,
                'due_date' => $charge->dueDate->value,
                'contract_id' => $tenancy?->contractPublicId,
                'unit' => $tenancy?->unitName,
                'amount' => $allocation->amount->amount,
            ];
        }
        $contracts = [];
        foreach ($tenancies as $tenancy) {
            $contracts[] = ['id' => $tenancy->contractPublicId, 'unit' => $tenancy->unitName];
        }
        $approver = $this->context->userId;
        $logo = $this->logos->current();
        return [
            'version' => self::SNAPSHOT_VERSION,
            'number' => $number,
            'issued_on' => $now->setTimezone($zone)->format('Y-m-d'),
            'issuer' => ['name' => $this->issuer->displayName(), 'locale' => $this->issuer->locale()]
                + ($logo === null ? [] : ['logo' => $logo]),
            'renter' => ['id' => $renter->publicId, 'name' => $renter->name],
            'contracts' => $contracts,
            'payment' => [
                'id' => $payment->publicId,
                'received_on' => $payment->receivedOn->value,
                'method' => $payment->method,
                'reference' => $payment->reference,
            ],
            'currency' => $payment->amount->currency,
            'amount' => $payment->amount->amount,
            'lines' => $lines,
            'unallocated' => $payment->amount->amount - $allocated,
            'approved_at' => ($payment->createdAt ?? $now)->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s\Z'),
            'approved_by' => $approver === null ? null : $this->staff->name($approver),
            'replaces' => $replaces?->number,
        ];
    }

    /** @param array<int, Charge> $charges */
    private static function charge(array $charges, int $id): Charge
    {
        return $charges[$id] ?? throw new LogicException('Charge ' . $id . ' of a receipt line is not loaded.');
    }
}
