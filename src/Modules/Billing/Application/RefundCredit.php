<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeZone;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\PaymentMethod;
use RentalManager\Modules\Billing\Domain\TransactionDirection;
use RentalManager\Modules\Billing\Domain\TransactionDraft;
use RentalManager\Modules\Billing\Domain\TransactionKind;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * Staff record that they paid a renter's credit back (PLAN T5.6, DOMAIN §10): an outgoing `refund` transaction,
 * never more than the renter's credit, checked with every transaction of the renter locked so two refunds can't
 * both spend the same credit. Returns the refund's public id.
 */
final class RefundCredit
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly Ledgers $ledgers,
        private readonly Parties $parties,
        private readonly AuditLog $audit,
        private readonly EventRecorder $events,
        private readonly AccountRules $rules,
        private readonly Clock $clock
    ) {
    }

    /** @return list<string> */
    public static function methods(): array
    {
        return PaymentMethod::values();
    }

    public function __invoke(
        string $renterId,
        Money $amount,
        LocalDate $paidOn,
        string $method,
        ?string $reference
    ): string {
        return $this->work->run(function () use ($renterId, $amount, $paidOn, $method, $reference): string {
            $renter = $this->parties->find($renterId) ?? throw new NotFound('not_found', 'Renter not found.');
            $rules = $this->rules->current();
            $errors = [];
            if ($amount->currency !== $rules->currency) {
                $errors['amount'] = 'currency_mismatch';
            }
            if ($paidOn->compare($this->clock->today(new DateTimeZone($rules->timezone))) > 0) {
                $errors['paid_on'] = 'too_large';
            }
            if ($errors !== []) {
                ksort($errors);
                throw ValidationFailed::fields($errors);
            }
            $ledger = $this->ledgers->open([], [], $renter->id);
            $ledger->checkRefund($renter->id, $amount);
            $refund = $this->ledgers->post($ledger, new TransactionDraft(
                TransactionKind::Refund,
                TransactionDirection::Out,
                $renter->id,
                null,
                $amount,
                $paidOn,
                PaymentMethod::from($method),
                $reference
            ));
            $this->ledgers->store($ledger);
            $this->audit->record('credit.refunded', 'transaction', $refund->id, [], [
                'renter_id' => $renter->id,
                'amount' => $amount->amount,
                'currency' => $amount->currency,
                'paid_on' => $paidOn->value,
                'method' => $method,
                'credit_left' => $ledger->credit($renter->id, $amount->currency)->amount,
            ]);
            $this->events->record('credit.refunded', [
                'transaction_id' => $refund->publicId,
                'renter_id' => $renter->publicId,
                'amount' => $amount->amount,
                'currency' => $amount->currency,
            ]);
            return $refund->publicId;
        });
    }
}
