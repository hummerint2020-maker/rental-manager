<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Domain;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/**
 * What a contract says: who, which unit, the dates and the money terms. The schedule rules (dates, frequency,
 * due day, increase, deposit) are checked by Billing when the schedule is calculated; errors() checks the rest.
 */
final class ContractTerms
{
    public const MAX_GRACE_DAYS = 90;
    /** 100%, in basis points. */
    public const MAX_LATE_FEE_PERCENT = 10000;
    public const TERMS_MAX = 10000;

    public function __construct(
        public readonly int $unitId,
        public readonly int $renterId,
        public readonly LocalDate $startDate,
        public readonly LocalDate $endDate,
        public readonly ?LocalDate $trackingStartDate,
        public readonly Money $rent,
        public readonly int $frequency,
        public readonly ?int $dueDay,
        public readonly int $graceDays,
        public readonly LateFeeType $lateFeeType,
        public readonly int $lateFeeValue,
        public readonly string $increaseType,
        public readonly int $increaseValue,
        public readonly Money $deposit,
        public readonly bool $depositCarriedOver,
        public readonly ?string $text
    ) {
    }

    /** @return array<string, string> field => reason */
    public function errors(): array
    {
        $errors = [];
        if ($this->graceDays < 0 || $this->graceDays > self::MAX_GRACE_DAYS) {
            $errors['grace_days'] = 'not_allowed';
        }
        $lateFee = match ($this->lateFeeType) {
            LateFeeType::None => $this->lateFeeValue === 0,
            LateFeeType::Fixed => $this->lateFeeValue > 0,
            LateFeeType::Percent => $this->lateFeeValue > 0 && $this->lateFeeValue <= self::MAX_LATE_FEE_PERCENT,
        };
        if (!$lateFee) {
            $errors['late_fee_value'] = 'invalid';
        }
        if ($this->text !== null && mb_strlen($this->text) > self::TERMS_MAX) {
            $errors['terms'] = 'too_long';
        }
        return $errors;
    }

    /** The day the contract stops covering the unit: the termination day when there is one, else the end date. */
    public function effectiveEnd(?LocalDate $terminationDate): LocalDate
    {
        return $terminationDate ?? $this->endDate;
    }

    /** @return array<string, int|string|bool|null> */
    public function toArray(): array
    {
        return [
            'start_date' => $this->startDate->value,
            'end_date' => $this->endDate->value,
            'tracking_start_date' => $this->trackingStartDate?->value,
            'rent_amount' => $this->rent->amount,
            'currency' => $this->rent->currency,
            'frequency' => $this->frequency,
            'due_day' => $this->dueDay,
            'grace_days' => $this->graceDays,
            'late_fee_type' => $this->lateFeeType->value,
            'late_fee_value' => $this->lateFeeValue,
            'increase_type' => $this->increaseType,
            'increase_value' => $this->increaseValue,
            'deposit_amount' => $this->deposit->amount,
            'deposit_carried_over' => $this->depositCarriedOver,
            'terms' => $this->text,
        ];
    }
}
