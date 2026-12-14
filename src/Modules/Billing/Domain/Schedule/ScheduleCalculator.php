<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Schedule;

use InvalidArgumentException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Money\RoundingMode;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\ChargeType;

/**
 * Turns contract terms into charges, exactly as DOMAIN §7 describes: periods anchored on the start date with the day
 * clamped to the month, a prorated last period, yearly increases that compound, and the deposit.
 */
final class ScheduleCalculator
{
    private const BASIS_POINTS = 10000;

    public function __construct(private readonly RoundingMode $mode, private readonly int $unit)
    {
        if ($unit < 1) {
            throw new InvalidArgumentException('The rounding unit must be positive.');
        }
    }

    /** @return list<ScheduledCharge> the deposit first, then rent in period order */
    public function schedule(ScheduleTerms $terms): array
    {
        if ($terms->errors() !== []) {
            throw new InvalidArgumentException('Check the schedule terms before calculating.');
        }
        $lines = [];
        $deposit = $terms->deposit;
        if ($deposit !== null && $deposit->amount > 0 && !$terms->depositCarriedOver) {
            $lines[] = new ScheduledCharge(
                ChargeType::Deposit,
                $terms->startDate,
                $terms->startDate,
                $terms->startDate,
                $deposit
            );
        }
        return array_merge($lines, $this->rent(
            $terms,
            null,
            fn (int $year): Money => $this->rentInYear($terms, $year)
        ));
    }

    /**
     * The rent charges an amendment makes (DOMAIN §6, amendment): every scheduled rent period that starts on or after
     * $effective, charged from $newRent. The new rent is the rent of the first such period's contract year; later
     * anniversaries raise it with the contract's increase rule, and the last period is prorated as usual.
     *
     * @return list<ScheduledCharge> rent in period order
     */
    public function amended(ScheduleTerms $terms, LocalDate $effective, Money $newRent): array
    {
        if ($terms->errors() !== []) {
            throw new InvalidArgumentException('Check the schedule terms before calculating.');
        }
        if ($newRent->amount <= 0 || $newRent->currency !== $terms->rent->currency) {
            throw new InvalidArgumentException('The new rent must be positive and in the contract currency.');
        }
        $firstYear = null;
        return $this->rent($terms, $effective, function (int $year) use ($terms, $newRent, &$firstYear): Money {
            $firstYear ??= $year;
            return $this->increased($newRent, $terms, $year - $firstYear);
        });
    }

    /**
     * Rent lines in period order, skipping periods before the tracking start and, when given, before $from.
     *
     * @param callable(int): Money $rentForYear the full-period rent in a contract year (0 = the first year)
     * @return list<ScheduledCharge>
     */
    private function rent(ScheduleTerms $terms, ?LocalDate $from, callable $rentForYear): array
    {
        $lines = [];
        $count = $terms->periodCount();
        for ($period = 0; $period < $count; ++$period) {
            $start = $terms->startDate->addMonthsClamped($period * $terms->frequency);
            if (
                ($terms->trackingStartDate !== null && $start->compare($terms->trackingStartDate) < 0)
                || ($from !== null && $start->compare($from) < 0)
            ) {
                continue;
            }
            $next = $terms->startDate->addMonthsClamped(($period + 1) * $terms->frequency);
            $fullEnd = $next->addDays(-1);
            $rent = $rentForYear(intdiv($period * $terms->frequency, 12));
            $end = $fullEnd;
            $prorated = false;
            if ($fullEnd->compare($terms->endDate) > 0) {
                $end = $terms->endDate;
                $prorated = true;
                $rent = $this->prorate($rent, $start, $fullEnd, $end);
            }
            $due = $terms->dueDay === null ? $start : $start->withDayClamped($terms->dueDay);
            $lines[] = new ScheduledCharge(ChargeType::Rent, $start, $end, $due, $rent, $prorated);
        }
        return $lines;
    }

    /**
     * The share of a period's rent for the days from its start to $end, inclusive, rounded with the account rule.
     * Termination uses this for the period it falls in.
     */
    public function prorate(Money $rent, LocalDate $periodStart, LocalDate $periodEnd, LocalDate $end): Money
    {
        if ($end->compare($periodStart) < 0 || $end->compare($periodEnd) > 0) {
            throw new InvalidArgumentException('The new end must fall inside the period.');
        }
        $days = $periodStart->daysUntil($end) + 1;
        $full = $periodStart->daysUntil($periodEnd) + 1;
        return $days === $full ? $rent : $rent->multiplyRatio($days, $full, $this->mode, $this->unit);
    }

    /** The rent after $years anniversaries, each increase rounded and then compounded on. */
    public function rentInYear(ScheduleTerms $terms, int $years): Money
    {
        return $this->increased($terms->rent, $terms, $years);
    }

    private function increased(Money $rent, ScheduleTerms $terms, int $years): Money
    {
        for ($year = 0; $year < $years; ++$year) {
            $rent = match ($terms->increaseType) {
                IncreaseType::None => $rent,
                IncreaseType::Percent => $rent->multiplyRatio(
                    self::BASIS_POINTS + $terms->increaseValue,
                    self::BASIS_POINTS,
                    $this->mode,
                    $this->unit
                ),
                IncreaseType::Fixed => $rent->add(new Money($terms->increaseValue, $rent->currency)),
            };
        }
        return $rent;
    }
}
