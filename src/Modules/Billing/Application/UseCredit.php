<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * Staff put a renter's credit towards one of the renter's open charges (PLAN T5.6, DOMAIN §10). The credit is
 * taken from the renter's oldest transactions that still have money left, as new allocations on them; it never
 * goes past the credit, so credit never turns negative. No receipt is issued: the money's own receipts already
 * stand. Returns the charge's public id.
 */
final class UseCredit
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly Ledgers $ledgers,
        private readonly ChargeStore $charges,
        private readonly Parties $parties,
        private readonly AuditLog $audit,
        private readonly EventRecorder $events,
        private readonly AccountRules $rules
    ) {
    }

    public function __invoke(string $renterId, string $chargeId, Money $amount): string
    {
        return $this->work->run(function () use ($renterId, $chargeId, $amount): string {
            $renter = $this->parties->find($renterId) ?? throw new NotFound(
                'not_found',
                'Renter not found.'
            );
            $errors = [];
            $charge = $this->charges->find($chargeId);
            // Another renter's charge reads as missing, like another account's.
            if ($charge === null || $charge->renterId !== $renter->id) {
                $errors['charge_id'] = 'not_found';
            }
            if ($amount->currency !== $this->rules->current()->currency) {
                $errors['amount'] = 'currency_mismatch';
            }
            if ($errors !== [] || $charge === null) {
                ksort($errors);
                throw ValidationFailed::fields($errors);
            }
            $ledger = $this->ledgers->open([], [$charge->id], $renter->id);
            $allocations = $ledger->useCredit($renter->id, $charge->id, $amount);
            $this->ledgers->store($ledger);
            $left = $ledger->credit($renter->id, $amount->currency);
            $this->audit->record('credit.allocated', 'charge', $charge->id, [], [
                'renter_id' => $renter->id,
                'amount' => $amount->amount,
                'currency' => $amount->currency,
                'allocations' => count($allocations),
                'credit_left' => $left->amount,
            ]);
            $this->events->record('credit.allocated', [
                'renter_id' => $renter->publicId,
                'charge_id' => $charge->publicId,
                'amount' => $amount->amount,
                'currency' => $amount->currency,
            ]);
            return $charge->publicId;
        });
    }
}
