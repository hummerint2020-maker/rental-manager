<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Money;

use InvalidArgumentException;
use OverflowException;

final class Money
{
    public readonly int $amount;

    public function __construct(mixed $amount, public readonly string $currency)
    {
        // WordPress callers may use weak scalar typing. Never coerce floats into money.
        if (!is_int($amount) || preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            throw new InvalidArgumentException('Expected integer minor units and a three-letter uppercase currency.');
        }
        $this->amount = $amount;
    }

    public function add(self $other): self
    {
        $this->assertCurrency($other);
        return new self(self::addIntegers($this->amount, $other->amount), $this->currency);
    }

    public function sub(self $other): self
    {
        $this->assertCurrency($other);
        if (
            ($other->amount > 0 && $this->amount < PHP_INT_MIN + $other->amount)
            || ($other->amount < 0 && $this->amount > PHP_INT_MAX + $other->amount)
        ) {
            throw new OverflowException('Amount exceeds the integer range.');
        }
        return new self($this->amount - $other->amount, $this->currency);
    }

    public function compare(self $other): int
    {
        $this->assertCurrency($other);
        return $this->amount <=> $other->amount;
    }

    private function assertCurrency(self $other): void
    {
        if ($other->currency !== $this->currency) {
            throw new InvalidArgumentException('Money currencies must match.');
        }
    }

    private static function addIntegers(int $a, int $b): int
    {
        if (($b > 0 && $a > PHP_INT_MAX - $b) || ($b < 0 && $a < PHP_INT_MIN - $b)) {
            throw new OverflowException('Amount exceeds the integer range.');
        }
        return $a + $b;
    }

    /**
     * @param list<mixed> $weights
     * @return list<self>
     */
    public function allocate(array $weights): array
    {
        if (!array_is_list($weights)) {
            throw new InvalidArgumentException('Allocation weights must be an ordered list.');
        }
        $total = 0;
        foreach ($weights as $weight) {
            if (!is_int($weight) || $weight < 0) {
                throw new InvalidArgumentException('Allocation weights must be nonnegative integers.');
            }
            $total = self::addIntegers($total, $weight);
        }
        if ($total === 0) {
            throw new InvalidArgumentException('At least one positive allocation weight is required.');
        }
        $parts = [];
        $remainders = [];
        $remaining = $this->amount;
        foreach ($weights as $index => $weight) {
            [$negative, , $remainders[$index]] = $this->divideProduct($weight, $total, 1);
            $parts[$index] = $this->amount < 0 ? $negative : -$negative;
            $remaining -= $parts[$index];
        }
        // PHP's stable sort preserves input order for equal fractional remainders.
        arsort($remainders, SORT_REGULAR);
        foreach (array_keys($remainders) as $index) {
            if ($remaining === 0) {
                break;
            }
            $step = $remaining <=> 0;
            $parts[$index] += $step;
            $remaining -= $step;
        }
        return array_map(fn (int $part): self => new self($part, $this->currency), $parts);
    }

    public function multiplyRatio(mixed $num, mixed $den, RoundingMode $mode, mixed $unit = 1): self
    {
        if (!is_int($num) || !is_int($den) || !is_int($unit) || $den <= 0 || $unit <= 0) {
            throw new InvalidArgumentException('Ratio and unit must be integers with positive denominator and unit.');
        }
        [$units, $minor, $remainder] = $this->divideProduct($num, $den, $unit);
        // Compare the discarded fraction against half a unit without doubling large integers.
        $half = intdiv($unit, 2);
        $cmp = $minor <=> $half;
        if ($cmp === 0) {
            $cmp = $unit % 2 === 0 ? $remainder <=> 0 : $remainder <=> ($den - $remainder);
        }
        if ($cmp > 0 || ($cmp === 0 && ($mode === RoundingMode::HalfUp || $units % 2 !== 0))) {
            $units = self::addIntegers($units, -1);
        }
        $isNegative = ($this->amount < 0) !== ($num < 0);
        $limit = $isNegative ? PHP_INT_MIN : -PHP_INT_MAX;
        if ($units < intdiv($limit, $unit)) {
            throw new OverflowException('Rounded amount exceeds the integer range.');
        }
        $rounded = $units * $unit;
        return new self($isNegative ? $rounded : -$rounded, $this->currency);
    }

    /**
     * Multiply by doubling exact (units, minor units, fraction) chunks, so neither
     * amount * numerator nor denominator * unit ever needs to fit in an integer.
     * Keep whole units negative to represent the magnitude of PHP_INT_MIN.
     * @return array{int, int, int}
     */
    private function divideProduct(int $numerator, int $denominator, int $unit): array
    {
        $amount = $this->amount > 0 ? -$this->amount : $this->amount;
        $factor = $numerator > 0 ? -$numerator : $numerator;
        $minor = intdiv($amount, $denominator);
        $chunk = [intdiv($minor, $unit), -($minor % $unit), -($amount % $denominator)];
        $result = [0, 0, 0];
        while ($factor !== 0) {
            if ($factor % 2 !== 0) {
                $result = self::addChunks($result, $chunk, $denominator, $unit);
            }
            $factor = intdiv($factor, 2);
            if ($factor !== 0) {
                $chunk = self::addChunks($chunk, $chunk, $denominator, $unit);
            }
        }
        return $result;
    }

    /**
     * @param array{int, int, int} $left
     * @param array{int, int, int} $right
     * @return array{int, int, int}
     */
    private static function addChunks(array $left, array $right, int $denominator, int $unit): array
    {
        [$carry, $fraction] = self::addDigits($left[2], $right[2], $denominator, 0);
        [$carry, $minor] = self::addDigits($left[1], $right[1], $unit, $carry);
        $whole = self::addIntegers($left[0], $right[0]);
        return [self::addIntegers($whole, -$carry), $minor, $fraction];
    }

    /** @return array{int, int} Carry and digit in the given base. */
    private static function addDigits(int $a, int $b, int $base, int $carry): array
    {
        $gap = $base - $b - $carry;
        return $a >= $gap ? [1, $a - $gap] : [0, $a + $b + $carry];
    }
}
