<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

use InvalidArgumentException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Money\RoundingMode;

/**
 * A contract's late fee terms (DOMAIN §13): none, a fixed amount in the charge's currency, or a percent in basis
 * points of the late charge's amount, rounded with the account rounding rule.
 */
final class LateFeeRule
{
    private const BASIS_POINTS = 10000;

    public function __construct(public readonly string $type, public readonly int $value)
    {
        if (!in_array($type, ['none', 'fixed', 'percent'], true) || $value < 0) {
            throw new InvalidArgumentException('Unknown late fee terms.');
        }
    }

    /** The fee for a late charge of $amount; null when the contract has none or it rounds to nothing. */
    public function fee(Money $amount, RoundingMode $mode, int $unit): ?Money
    {
        $fee = match ($this->type) {
            'fixed' => new Money($this->value, $amount->currency),
            'percent' => $amount->multiplyRatio($this->value, self::BASIS_POINTS, $mode, $unit),
            default => null,
        };
        return $fee === null || $fee->amount <= 0 ? null : $fee;
    }
}
