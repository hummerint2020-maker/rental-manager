<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Application;

use InvalidArgumentException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Leasing\Domain\ContractTerms;
use RentalManager\Modules\Leasing\Domain\LateFeeType;

/**
 * Reads contract terms from plain input: dates as YYYY-MM-DD, amounts as integer minor units of the account
 * currency, percents in basis points. Unknown keys are ignored; wrong types become field errors.
 */
final class ContractInput
{
    /** @var array<string, string> */
    private array $errors = [];

    /** @param array<string, mixed> $input */
    private function __construct(private readonly array $input)
    {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: ?ContractTerms, 1: array<string, string>}
     */
    public static function read(
        array $input,
        int $unitId,
        int $renterId,
        string $currency,
        int $defaultGraceDays,
        bool $depositCarriedOver = false
    ): array {
        $reader = new self($input);
        $start = $reader->date('start_date', true);
        $end = $reader->date('end_date', true);
        $tracking = $reader->date('tracking_start_date', false);
        $rent = $reader->integer('rent_amount', true, 0);
        $frequency = $reader->integer('frequency', true, 1);
        $dueDay = $reader->integer('due_day', false, null);
        $grace = $reader->integer('grace_days', false, $defaultGraceDays);
        $lateFeeType = LateFeeType::tryFrom($reader->text('late_fee_type') ?? LateFeeType::None->value);
        if ($lateFeeType === null) {
            $reader->errors['late_fee_type'] = 'not_allowed';
        }
        $lateFee = $reader->integer('late_fee_value', false, 0);
        $increaseType = $reader->text('increase_type') ?? 'none';
        $increase = $reader->integer('increase_value', false, 0);
        $deposit = $reader->integer('deposit_amount', false, 0);
        $text = $reader->text('terms');
        if ($reader->errors !== [] || $start === null || $end === null || $lateFeeType === null) {
            return [null, $reader->errors];
        }
        return [new ContractTerms(
            $unitId,
            $renterId,
            $start,
            $end,
            $tracking,
            new Money((int) $rent, $currency),
            (int) $frequency,
            $dueDay,
            (int) $grace,
            $lateFeeType,
            (int) $lateFee,
            $increaseType,
            (int) $increase,
            new Money((int) $deposit, $currency),
            $depositCarriedOver,
            $text === '' ? null : $text
        ), []];
    }

    private function date(string $field, bool $required): ?LocalDate
    {
        $value = $this->input[$field] ?? null;
        if ($value === null || $value === '') {
            if ($required) {
                $this->errors[$field] = 'required';
            }
            return null;
        }
        try {
            return is_string($value) ? new LocalDate($value) : throw new InvalidArgumentException();
        } catch (InvalidArgumentException) {
            $this->errors[$field] = 'invalid';
            return null;
        }
    }

    private function integer(string $field, bool $required, ?int $default): ?int
    {
        $value = $this->input[$field] ?? null;
        if ($value === null || $value === '') {
            if ($required) {
                $this->errors[$field] = 'required';
            }
            return $default;
        }
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?[0-9]{1,18}$/D', $value) === 1) {
            return (int) $value;
        }
        $this->errors[$field] = 'invalid';
        return $default;
    }

    private function text(string $field): ?string
    {
        $value = $this->input[$field] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            $this->errors[$field] = 'invalid';
            return null;
        }
        return trim($value);
    }
}
