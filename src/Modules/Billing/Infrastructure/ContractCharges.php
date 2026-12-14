<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Api\ChargeLine;
use RentalManager\Modules\Billing\Api\ChargeRef;
use RentalManager\Modules\Billing\Api\ChargeScheduler;
use RentalManager\Modules\Billing\Api\ContractChargeLinks;
use RentalManager\Modules\Billing\Api\ContractSchedule;
use RentalManager\Modules\Billing\Application\ChargeLedger;
use RentalManager\Modules\Billing\Application\ChargeStore;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\ChargeDraft;
use RentalManager\Modules\Billing\Domain\ChargeType;
use RentalManager\Modules\Billing\Domain\Schedule\IncreaseType;
use RentalManager\Modules\Billing\Domain\Schedule\ScheduleCalculator;
use RentalManager\Modules\Billing\Domain\Schedule\ScheduledCharge;
use RentalManager\Modules\Billing\Domain\Schedule\ScheduleTerms;
use RentalManager\Modules\Settings\Api\AccountRules;

/** Maps the ChargeScheduler Api onto the charge ledger and its DTOs. */
final class ContractCharges implements ChargeScheduler
{
    public function __construct(
        private readonly ChargeLedger $ledger,
        private readonly ChargeStore $charges,
        private readonly AccountRules $rules
    ) {
    }

    public function schedule(ContractSchedule $terms): array
    {
        return array_map(static fn (ScheduledCharge $line): ChargeLine => new ChargeLine(
            $line->type->value,
            $line->periodStart,
            $line->periodEnd,
            $line->dueDate,
            $line->amount
        ), $this->calculator()->schedule($this->terms($terms)));
    }

    public function amendRent(
        ContractChargeLinks $links,
        ContractSchedule $terms,
        LocalDate $effective,
        Money $newRent
    ): array {
        $drafts = array_map(static fn (ScheduledCharge $line): ChargeDraft => new ChargeDraft(
            ChargeType::Rent,
            $links->renterId,
            $links->contractId,
            $links->unitId,
            $line->periodStart,
            $line->periodEnd,
            $line->dueDate,
            $line->amount,
            $links->graceDays
        ), $this->calculator()->amended($this->terms($terms), $effective, $newRent));
        return array_map(self::ref(...), $this->ledger->amendRent($links->contractId, $effective, $drafts));
    }

    private function terms(ContractSchedule $terms): ScheduleTerms
    {
        $increase = IncreaseType::tryFrom($terms->increaseType);
        $schedule = new ScheduleTerms(
            $terms->startDate,
            $terms->endDate,
            $terms->rent,
            $terms->frequency,
            $terms->dueDay,
            $increase ?? IncreaseType::None,
            $terms->increaseValue,
            $terms->deposit,
            $terms->depositCarriedOver,
            $terms->trackingStartDate
        );
        $errors = $schedule->errors();
        if ($increase === null) {
            $errors['increase_type'] = 'not_allowed';
        }
        if ($errors !== []) {
            throw ValidationFailed::fields($errors);
        }
        return $schedule;
    }

    public function endContractOn(int $contractId, LocalDate $on): array
    {
        return array_map(self::ref(...), $this->ledger->endContractOn($contractId, $on, $this->calculator()));
    }

    public function transferDeposit(int $fromContractId, int $toContractId): void
    {
        $this->ledger->transferDeposit($fromContractId, $toContractId);
    }

    public function generateForContract(ContractChargeLinks $links, array $lines): array
    {
        $drafts = array_map(fn (ChargeLine $line): ChargeDraft => new ChargeDraft(
            self::type($line->type),
            $links->renterId,
            $links->contractId,
            $links->unitId,
            $line->periodStart,
            $line->periodEnd,
            $line->dueDate,
            $line->amount,
            $links->graceDays,
            $line->description
        ), $lines);
        return array_map(self::ref(...), $this->ledger->generate($drafts));
    }

    public function cancelFutureUnpaid(int $contractId, LocalDate $after, ?array $types = null): array
    {
        $kinds = $types === null ? null : array_map(self::type(...), $types);
        return array_map(self::ref(...), $this->ledger->cancelFutureUnpaid($contractId, $after, $kinds));
    }

    public function addCharge(
        ContractChargeLinks $links,
        string $type,
        Money $amount,
        LocalDate $dueDate,
        ?string $description
    ): ChargeRef {
        return self::ref($this->ledger->add(new ChargeDraft(
            self::type($type),
            $links->renterId,
            $links->contractId,
            $links->unitId,
            null,
            null,
            $dueDate,
            $amount,
            $links->graceDays,
            $description
        )));
    }

    public function waive(string $chargeId, string $reason): ChargeRef
    {
        return self::ref($this->ledger->waive($chargeId, $reason));
    }

    public function chargesOf(int $contractId): array
    {
        return array_map(self::ref(...), $this->charges->ofContract($contractId));
    }

    public static function ref(Charge $charge): ChargeRef
    {
        return new ChargeRef(
            $charge->id,
            $charge->publicId,
            $charge->type->value,
            $charge->status()->value,
            $charge->periodStart,
            $charge->periodEnd(),
            $charge->dueDate,
            $charge->amount(),
            $charge->paid(),
            $charge->description
        );
    }

    private function calculator(): ScheduleCalculator
    {
        $rules = $this->rules->current();
        return new ScheduleCalculator($rules->roundingMode, $rules->roundingUnit);
    }

    private static function type(string $type): ChargeType
    {
        return ChargeType::tryFrom($type)
            ?? throw new DomainRuleException('invalid_charge_type', 'Unknown charge type.', ['type' => $type]);
    }
}
