<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\ChargeDraft;
use RentalManager\Modules\Billing\Domain\ChargeType;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * Staff add a charge by hand to a contract, such as a utility bill, or waive what is left on a charge with a reason
 * (PLAN T5.7, DOMAIN §8). A deposit is never waived. Each returns the charge's public id.
 */
final class ManageCharges
{
    /** What staff may add by hand; rent and deposits come from the contract's schedule. */
    public const TYPES = [ChargeType::Utility, ChargeType::Maintenance, ChargeType::Other];

    /** Contracts that still take charges: not a draft, and not discarded. */
    private const OPEN_CONTRACTS = ['active', 'ended', 'terminated'];

    public function __construct(
        private readonly UnitOfWork $work,
        private readonly ChargeLedger $ledger,
        private readonly Parties $parties,
        private readonly EventRecorder $events,
        private readonly AccountRules $rules
    ) {
    }

    /** @return list<string> */
    public static function types(): array
    {
        return array_map(static fn (ChargeType $type): string => $type->value, self::TYPES);
    }

    public function add(
        string $contractId,
        string $type,
        Money $amount,
        LocalDate $dueDate,
        ?string $description
    ): string {
        return $this->work->run(function () use ($contractId, $type, $amount, $dueDate, $description): string {
            $errors = [];
            $tenancy = $this->parties->tenancy($contractId);
            if ($tenancy === null) {
                $errors['contract_id'] = 'not_found';
            } elseif (!in_array($tenancy->status, self::OPEN_CONTRACTS, true)) {
                $errors['contract_id'] = 'not_allowed';
            }
            if ($amount->currency !== $this->rules->current()->currency) {
                $errors['amount'] = 'currency_mismatch';
            }
            if ($errors !== [] || $tenancy === null) {
                ksort($errors);
                throw ValidationFailed::fields($errors);
            }
            $charge = $this->ledger->add(new ChargeDraft(
                ChargeType::from($type),
                $tenancy->renterId,
                $tenancy->contractId,
                $tenancy->unitId,
                null,
                null,
                $dueDate,
                $amount,
                $tenancy->graceDays,
                $description
            ));
            $this->events->record('charge.added', [
                'charge_id' => $charge->publicId,
                'contract_id' => $tenancy->contractPublicId,
                'unit_id' => $tenancy->unitPublicId,
                'type' => $charge->type->value,
                'amount' => $amount->amount,
                'currency' => $amount->currency,
            ]);
            return $charge->publicId;
        });
    }

    public function waive(string $chargeId, string $reason): string
    {
        return $this->work->run(function () use ($chargeId, $reason): string {
            $charge = $this->ledger->waive($chargeId, $reason);
            $this->events->record('charge.waived', [
                'charge_id' => $charge->publicId,
                'waived' => $charge->waived()?->amount,
                'currency' => $charge->amount()->currency,
            ]);
            return $charge->publicId;
        });
    }
}
