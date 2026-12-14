<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use InvalidArgumentException;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\ChargeDraft;
use RentalManager\Modules\Billing\Domain\ChargeStatus;
use RentalManager\Modules\Billing\Domain\ChargeType;
use RentalManager\Modules\Billing\Domain\TransactionDirection;
use RentalManager\Modules\Billing\Domain\TransactionDraft;
use RentalManager\Modules\Billing\Domain\TransactionKind;

/**
 * The opening balance of a contract that started before it was registered (DOMAIN §6, PLAN T4.4): arrears become
 * opening_balance charges, a deposit already held becomes an opening_deposit transaction allocated to the deposit
 * charge, and the renter's credit an unallocated opening_credit transaction. None of them gets a receipt, so no
 * receipt number is used. Runs inside the caller's unit of work, after the contract's charges exist.
 */
final class Openings
{
    public function __construct(
        private readonly ChargeStore $charges,
        private readonly TransactionStore $transactions,
        private readonly AuditLog $audit,
        private readonly AccountContext $context,
        private readonly Clock $clock
    ) {
    }

    /** @param list<ChargeDraft> $arrears opening_balance charges of this contract */
    public function record(
        int $contractId,
        int $renterId,
        LocalDate $asOf,
        array $arrears,
        ?Money $depositHeld,
        ?Money $credit
    ): void {
        $now = $this->clock->now();
        $actor = $this->context->userId;
        $owed = null;
        foreach ($arrears as $draft) {
            if ($draft->type !== ChargeType::OpeningBalance || $draft->contractId !== $contractId) {
                throw new InvalidArgumentException('Opening arrears are opening_balance charges of the contract.');
            }
            $charge = $this->charges->add($draft, $actor, $now);
            $owed = $owed === null ? $charge->amount() : $owed->add($charge->amount());
        }
        if ($depositHeld !== null) {
            $deposit = null;
            foreach ($this->charges->ofContract($contractId, true) as $charge) {
                if (
                    $charge->type === ChargeType::Deposit
                    && !in_array($charge->status(), [ChargeStatus::Cancelled, ChargeStatus::Waived], true)
                ) {
                    $deposit = $charge;
                    break;
                }
            }
            if ($deposit === null) {
                throw new DomainRuleException(
                    'opening_deposit_without_charge',
                    'The contract has no deposit charge to hold this amount.'
                );
            }
            $deposit->recordPaid($deposit->paid()->add($depositHeld));
            $transaction = $this->transactions->post(new TransactionDraft(
                TransactionKind::OpeningDeposit,
                TransactionDirection::In,
                $renterId,
                $contractId,
                $depositHeld,
                $asOf
            ), $actor, $now);
            $this->transactions->allocate($transaction, $deposit->id, $depositHeld, $actor, $now);
            $this->charges->save($deposit, $actor, $now);
        }
        if ($credit !== null) {
            $this->transactions->post(new TransactionDraft(
                TransactionKind::OpeningCredit,
                TransactionDirection::In,
                $renterId,
                $contractId,
                $credit,
                $asOf
            ), $actor, $now);
        }
        if ($arrears !== [] || $depositHeld !== null || $credit !== null) {
            $this->audit->record('opening_balance.recorded', 'contract', $contractId, [], [
                'arrears' => count($arrears),
                'arrears_total' => $owed?->amount ?? 0,
                'deposit_held' => $depositHeld?->amount ?? 0,
                'credit' => $credit?->amount ?? 0,
                'as_of' => $asOf->value,
            ]);
        }
    }
}
