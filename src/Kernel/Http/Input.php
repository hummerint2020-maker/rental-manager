<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use InvalidArgumentException;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/**
 * Collects field errors for one request payload, then throws one ValidationFailed with all of them.
 * Reason codes are stable for clients: required, invalid, too_long, too_small, too_large, not_allowed, unknown.
 */
final class Input
{
    /** @var array<string, string> */
    private array $errors = [];

    /** @param array<string, mixed> $values */
    public function __construct(private readonly array $values)
    {
    }

    /** Reject fields that the endpoint does not accept, so typos and smuggled ids fail loudly. */
    public function only(string ...$allowed): self
    {
        foreach (array_keys($this->values) as $field) {
            if (!in_array((string) $field, $allowed, true)) {
                $this->errors[(string) $field] = 'unknown';
            }
        }
        return $this;
    }

    public function string(string $field, bool $required = true, int $max = 255): ?string
    {
        $value = $this->present($field, $required);
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            return $this->fail($field, 'invalid');
        }
        $value = trim($value);
        if ($value === '') {
            return $required ? $this->fail($field, 'required') : null;
        }
        if (mb_strlen($value, 'UTF-8') > $max || preg_match('//u', $value) !== 1) {
            return $this->fail($field, mb_check_encoding($value, 'UTF-8') ? 'too_long' : 'invalid');
        }
        return $value;
    }

    public function int(string $field, bool $required = true, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): ?int
    {
        $value = $this->present($field, $required);
        if ($value === null) {
            return null;
        }
        if (is_string($value) && preg_match('/^-?[0-9]{1,18}$/D', $value) === 1) {
            $value = (int) $value;
        }
        if (!is_int($value)) {
            return $this->fail($field, 'invalid');
        }
        if ($value < $min) {
            return $this->fail($field, 'too_small');
        }
        return $value > $max ? $this->fail($field, 'too_large') : $value;
    }

    public function bool(string $field, bool $required = true): ?bool
    {
        $value = $this->present($field, $required);
        return $value === null || is_bool($value) ? $value : $this->fail($field, 'invalid');
    }

    /** @param list<string> $allowed */
    public function enum(string $field, array $allowed, bool $required = true): ?string
    {
        $value = $this->present($field, $required);
        if ($value === null) {
            return null;
        }
        return is_string($value) && in_array($value, $allowed, true) ? $value : $this->fail($field, 'not_allowed');
    }

    public function date(string $field, bool $required = true): ?LocalDate
    {
        $value = $this->present($field, $required);
        if ($value === null) {
            return null;
        }
        try {
            return is_string($value) ? new LocalDate($value) : $this->fail($field, 'invalid');
        } catch (InvalidArgumentException) {
            return $this->fail($field, 'invalid');
        }
    }

    /** Money in JSON is {"amount": <int minor units>, "currency": "EGP"}; floats are rejected. */
    public function money(string $field, bool $required = true, bool $positive = true): ?Money
    {
        $value = $this->present($field, $required);
        if ($value === null) {
            return null;
        }
        if (
            !is_array($value) || array_keys($value) !== ['amount', 'currency'] || !is_int($value['amount'])
            || !is_string($value['currency'])
        ) {
            return $this->fail($field, 'invalid');
        }
        try {
            $money = new Money($value['amount'], $value['currency']);
        } catch (InvalidArgumentException) {
            return $this->fail($field, 'invalid');
        }
        return $positive && $value['amount'] <= 0 ? $this->fail($field, 'too_small') : $money;
    }

    /** Throws one ValidationFailed carrying every field error collected so far. */
    public function validate(): void
    {
        if ($this->errors !== []) {
            ksort($this->errors);
            throw ValidationFailed::fields($this->errors);
        }
    }

    private function present(string $field, bool $required): mixed
    {
        if (!array_key_exists($field, $this->values) || $this->values[$field] === null) {
            if ($required) {
                $this->fail($field, 'required');
            }
            return null;
        }
        return $this->values[$field];
    }

    /** @return null Lets validators write `return $this->fail(...)` (native `null` needs PHP 8.2). */
    private function fail(string $field, string $reason): mixed
    {
        $this->errors[$field] ??= $reason;
        return null;
    }
}
