<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeZone;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\PermissionDenied;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\ChargeType;
use RentalManager\Modules\Billing\Domain\Deposit\SettlementStatus;
use RentalManager\Modules\Billing\Domain\Ledger\Allocation;
use RentalManager\Modules\Billing\Domain\Ledger\Ledger;
use RentalManager\Modules\Billing\Domain\TransactionDirection;
use RentalManager\Modules\Billing\Domain\TransactionDraft;
use RentalManager\Modules\Billing\Domain\TransactionKind;
use RentalManager\Modules\Documents\Api\GeneratedDocuments;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * The owner reverses a payment (PLAN T5.5, DOMAIN §11), after typing their password again. In one Unit of Work:
 * the payment is marked reversed and a `reversal` transaction posted against it, its allocations are released so
 * the charges open again, and its receipt is voided with the reason, the owner and the time; the voided receipt
 * stays readable. The kept receipt PDF is dropped so the next download shows the void line. Reversing again is a
 * 409. Returns the payment's public id.
 */
final class ReversePayment
{
    public const REASON_MAX = 500;

    public function __construct(
        private readonly UnitOfWork $work,
        private readonly TransactionStore $transactions,
        private readonly Ledgers $ledgers,
        private readonly ReceiptStore $receipts,
        private readonly PasswordCheck $passwords,
        private readonly GeneratedDocuments $documents,
        private readonly AuditLog $audit,
        private readonly EventRecorder $events,
        private readonly AccountRules $rules,
        private readonly AccountContext $context,
        private readonly Clock $clock,
        private readonly DepositStore $settlements,
        private readonly DepositChains $chains,
        private readonly EventScopes $scopes,
        private readonly Parties $parties
    ) {
    }

    public function __invoke(string $publicId, string $reason, string $password): string
    {
        $found = $this->transactions->find($publicId);
        if ($found === null || $found->kind !== TransactionKind::Payment) {
            throw new NotFound('not_found', 'Payment not found.');
        }
        $userId = $this->context->userId ?? throw new PermissionDenied('forbidden', 'Sign in again.');
        if (!$this->passwords->matches($userId, $password)) {
            throw new DomainRuleException('password_incorrect', 'The password is incorrect.');
        }
        return $this->work->run(function () use ($found, $reason, $userId): string {
            $ledger = $this->ledgers->open([$found->id], [], $found->renterId);
            $payment = $ledger->transaction($found->id);
            if (!$payment->posted()) {
                throw new Conflict('transaction_already_reversed', 'This payment is already reversed.');
            }
            $this->assertDepositNotSettled($ledger, $payment->id);
            $released = $ledger->reverse($payment->id);
            $now = $this->clock->now();
            $today = $this->clock->today(new DateTimeZone($this->rules->current()->timezone));
            $reversal = $this->ledgers->post($ledger, new TransactionDraft(
                TransactionKind::Reversal,
                TransactionDirection::Out,
                $payment->renterId,
                $payment->contractId,
                $payment->amount,
                $today,
                reversesTransactionId: $payment->id
            ));
            $this->ledgers->store($ledger);
            $receipt = $this->receipts->byTransaction($payment->id, true);
            if ($receipt !== null) {
                $receipt->void($reason, $userId, $now);
                $this->receipts->save($receipt, $now);
                $this->documents->discard(ReceiptPdfs::DOCUMENT_TYPE, ReceiptPdfs::OWNER_TYPE, $receipt->id);
            }
            $this->audit->record('payment.reversed', 'transaction', $payment->id, ['status' => 'posted'], [
                'status' => 'reversed',
                'reversal_id' => $reversal->id,
                'released_allocations' => count($released),
                'receipt_id' => $receipt?->id,
            ], ['reason' => $reason]);
            $this->events->record('payment.reversed', [
                'transaction_id' => $payment->publicId,
                'reversal_id' => $reversal->publicId,
                'receipt_id' => $receipt?->publicId,
                'renter_id' => $this->parties->byId($payment->renterId)?->publicId,
                'amount' => $payment->amount->amount,
                'currency' => $payment->amount->currency,
            ] + $this->scopes->ofCharges(array_values(array_map(
                static fn (Allocation $allocation): Charge => $ledger->charge($allocation->chargeId),
                $released
            ))));
            return $payment->publicId;
        });
    }

    /**
     * A deposit that was settled was paid back or used up; taking the payment that made it would leave less than
     * nothing held. The settlement is reversed first (DOMAIN §12).
     */
    private function assertDepositNotSettled(Ledger $ledger, int $paymentId): void
    {
        foreach ($ledger->liveAllocations() as $allocation) {
            if ($allocation->transactionId !== $paymentId) {
                continue;
            }
            $charge = $ledger->charge($allocation->chargeId);
            if ($charge->type !== ChargeType::Deposit || $charge->contractId === null) {
                continue;
            }
            $settlement = $this->settlements->current($this->chains->holder($charge->contractId));
            if ($settlement?->status() === SettlementStatus::Finalized) {
                throw new DomainRuleException(
                    'deposit_settled',
                    'This payment went to a deposit that was settled. Reverse the settlement first.'
                );
            }
        }
    }
}
