<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use InvalidArgumentException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Api\ChargeRef;
use RentalManager\Modules\Billing\Api\ExpenseCharges;
use RentalManager\Modules\Billing\Api\PayerDirectory;
use RentalManager\Modules\Billing\Api\PropertyUnit;
use RentalManager\Modules\Billing\Application\ChargeLedger;
use RentalManager\Modules\Billing\Application\ChargeStore;
use RentalManager\Modules\Billing\Domain\ChargeDraft;
use RentalManager\Modules\Billing\Domain\ChargeType;

/** Billing's side of DOMAIN §14: an expense the renter pays becomes a utility or maintenance charge. */
final class ExpenseChargeAdapter implements ExpenseCharges
{
    public function __construct(
        private readonly PayerDirectory $directory,
        private readonly ChargeLedger $ledger,
        private readonly ChargeStore $charges
    ) {
    }

    public function unit(string $publicId): ?PropertyUnit
    {
        return $this->directory->unit($publicId);
    }

    public function units(array $unitIds): array
    {
        return $unitIds === [] ? [] : $this->directory->units($unitIds);
    }

    public function chargeUnit(
        int $unitId,
        LocalDate $on,
        string $type,
        Money $amount,
        LocalDate $dueDate,
        ?string $description
    ): ?ChargeRef {
        $lease = $this->directory->leaseOn($unitId, $on);
        if ($lease === null) {
            return null;
        }
        $kind = ChargeType::from($type);
        if ($kind !== ChargeType::Utility && $kind !== ChargeType::Maintenance) {
            throw new InvalidArgumentException('An expense is charged as a utility or maintenance charge only.');
        }
        return ContractCharges::ref($this->ledger->add(new ChargeDraft(
            $kind,
            $lease->renterId,
            $lease->contractId,
            $lease->unitId,
            null,
            null,
            $dueDate,
            $amount,
            $lease->graceDays,
            $description
        )));
    }

    public function charges(array $chargeIds): array
    {
        $found = [];
        foreach ($this->charges->byIds(array_values(array_unique($chargeIds))) as $charge) {
            $found[$charge->id] = ContractCharges::ref($charge);
        }
        return $found;
    }

    public function cancel(int $chargeId): ChargeRef
    {
        return ContractCharges::ref($this->ledger->cancel($chargeId));
    }

    public function rentedUnits(int $renterId): array
    {
        return $this->directory->rentedUnits($renterId);
    }
}
