<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Application;

use InvalidArgumentException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Leasing\Domain\OpeningBalance;
use RentalManager\Modules\Leasing\Domain\OpeningLine;

/**
 * Reads an opening balance from plain input: {"arrears": [{"description", "due_date", "amount"}], "deposit_held",
 * "credit"}, amounts as integer minor units of the account currency. A missing, empty or zero deposit_held or credit
 * means none. Wrong types become field errors under opening_balance.
 */
final class OpeningInput
{
    /**
     * @param array<string, mixed> $input
     * @return array{0: ?OpeningBalance, 1: array<string, string>}
     */
    public static function read(array $input, string $currency): array
    {
        $errors = [];
        $arrears = [];
        $lines = $input['arrears'] ?? [];
        if (!is_array($lines) || !array_is_list($lines)) {
            $errors['opening_balance.arrears'] = 'invalid';
            $lines = [];
        }
        foreach ($lines as $index => $line) {
            $field = 'opening_balance.arrears.' . $index . '.';
            if (!is_array($line)) {
                $errors[$field . 'description'] = 'invalid';
                continue;
            }
            $description = $line['description'] ?? '';
            if (!is_string($description)) {
                $errors[$field . 'description'] = 'invalid';
                $description = '';
            }
            $due = null;
            try {
                $due = is_string($line['due_date'] ?? null)
                    ? new LocalDate($line['due_date'])
                    : throw new InvalidArgumentException();
            } catch (InvalidArgumentException) {
                $errors[$field . 'due_date'] = isset($line['due_date']) ? 'invalid' : 'required';
            }
            $amount = self::integer($line['amount'] ?? null);
            if ($amount === null) {
                $errors[$field . 'amount'] = isset($line['amount']) ? 'invalid' : 'required';
            }
            if ($due !== null && $amount !== null) {
                $arrears[] = new OpeningLine(trim($description), $due, new Money($amount, $currency));
            }
        }
        $amounts = [];
        foreach (['deposit_held', 'credit'] as $name) {
            $value = $input[$name] ?? null;
            $amount = self::integer($value);
            if ($value !== null && $value !== '' && $amount === null) {
                $errors['opening_balance.' . $name] = 'invalid';
            }
            $amounts[$name] = $amount === null || $amount === 0 ? null : new Money($amount, $currency);
        }
        if ($errors !== []) {
            return [null, $errors];
        }
        return [new OpeningBalance($arrears, $amounts['deposit_held'], $amounts['credit']), []];
    }

    private static function integer(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?[0-9]{1,18}$/D', $value) === 1) {
            return (int) $value;
        }
        return null;
    }
}
