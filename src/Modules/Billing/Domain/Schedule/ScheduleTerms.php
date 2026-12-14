<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Schedule;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/**
 * The contract terms a schedule is calculated from. Check errors() before calculating: the keys are the
 * contract fields and the values say what is wrong with them.
 */
final class ScheduleTerms
{
    public const FREQUENCIES = [1, 3, 12];
    /** A safety cap, not a business rule: 50 years of monthly rent. See docs/QUESTIONS.md (T4.2). */
    public const MAX_PERIODS = 600;
    /** 100% a year, in basis points. */
    public const MAX_INCREASE_BASIS_POINTS = 10000;

    public function __construct(
        public readonly LocalDate $startDate,
        public readonly LocalDate $endDate,
        public readonly Money $rent,
        public readonly int $frequency,
        public readonly ?int $dueDay = null,
        public readonly IncreaseType $increaseType = IncreaseType::None,
        public readonly int $increaseValue = 0,
        public readonly ?Money $deposit = null,
        public readonly bool $depositCarriedOver = false,
        public readonly ?LocalDate $trackingStartDate = null
    ) {
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        $errors = [];
        if ($this->endDate->compare($this->startDate) < 0) {
            $errors['end_date'] = 'before_start';
        } elseif (in_array($this->frequency, self::FREQUENCIES, true) && $this->periodCount() > self::MAX_PERIODS) {
            $errors['end_date'] = 'too_long';
        }
        if (
            $this->trackingStartDate !== null
            && ($this->trackingStartDate->compare($this->startDate) < 0
                || $this->trackingStartDate->compare($this->endDate) > 0)
        ) {
            $errors['tracking_start_date'] = 'outside_contract';
        }
        if ($this->rent->amount <= 0) {
            $errors['rent_amount'] = 'not_positive';
        }
        if (!in_array($this->frequency, self::FREQUENCIES, true)) {
            $errors['frequency'] = 'not_allowed';
        }
        if ($this->dueDay !== null && ($this->dueDay < 1 || $this->dueDay > 31)) {
            $errors['due_day'] = 'not_allowed';
        }
        $increase = match ($this->increaseType) {
            IncreaseType::None => $this->increaseValue === 0,
            IncreaseType::Percent => $this->increaseValue > 0
                && $this->increaseValue <= self::MAX_INCREASE_BASIS_POINTS,
            IncreaseType::Fixed => $this->increaseValue > 0,
        };
        if (!$increase) {
            $errors['increase_value'] = 'invalid';
        }
        if (
            $this->deposit !== null
            && ($this->deposit->amount < 0 || $this->deposit->currency !== $this->rent->currency)
        ) {
            $errors['deposit_amount'] = 'invalid';
        }
        return $errors;
    }

    /** How many periods the contract has, counting from the start date. */
    public function periodCount(): int
    {
        [$startYear, $startMonth] = array_map('intval', explode('-', $this->startDate->value));
        [$endYear, $endMonth] = array_map('intval', explode('-', $this->endDate->value));
        $months = ($endYear - $startYear) * 12 + $endMonth - $startMonth;
        $count = intdiv(max($months, 0), $this->frequency) + 1;
        $last = fn (int $count): LocalDate => $this->startDate->addMonthsClamped(($count - 1) * $this->frequency);
        while ($count > 1 && $last($count)->compare($this->endDate) > 0) {
            --$count;
        }
        return $count;
    }
}
