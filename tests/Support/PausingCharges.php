<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Api\ChargeRef;
use RentalManager\Modules\Billing\Api\ChargeScheduler;
use RentalManager\Modules\Billing\Api\ContractChargeLinks;
use RentalManager\Modules\Billing\Api\ContractSchedule;

/** Runs a callback before a contract's charges are generated, so a test can act while activation holds its locks. */
final class PausingCharges implements ChargeScheduler
{
    /** @var callable(): void */
    private $pause;

    /** @param callable(): void $pause */
    public function __construct(private readonly ChargeScheduler $inner, callable $pause)
    {
        $this->pause = $pause;
    }

    public function schedule(ContractSchedule $terms): array
    {
        return $this->inner->schedule($terms);
    }

    public function generateForContract(ContractChargeLinks $links, array $lines): array
    {
        ($this->pause)();
        return $this->inner->generateForContract($links, $lines);
    }

    public function cancelFutureUnpaid(int $contractId, LocalDate $after, ?array $types = null): array
    {
        return $this->inner->cancelFutureUnpaid($contractId, $after, $types);
    }

    public function addCharge(
        ContractChargeLinks $links,
        string $type,
        Money $amount,
        LocalDate $dueDate,
        ?string $description
    ): ChargeRef {
        return $this->inner->addCharge($links, $type, $amount, $dueDate, $description);
    }

    public function waive(string $chargeId, string $reason): ChargeRef
    {
        return $this->inner->waive($chargeId, $reason);
    }

    public function endContractOn(int $contractId, LocalDate $on): array
    {
        return $this->inner->endContractOn($contractId, $on);
    }

    public function amendRent(
        ContractChargeLinks $links,
        ContractSchedule $terms,
        LocalDate $effective,
        Money $newRent
    ): array {
        return $this->inner->amendRent($links, $terms, $effective, $newRent);
    }

    public function transferDeposit(int $fromContractId, int $toContractId): void
    {
        $this->inner->transferDeposit($fromContractId, $toContractId);
    }

    public function chargesOf(int $contractId): array
    {
        return $this->inner->chargesOf($contractId);
    }
}
