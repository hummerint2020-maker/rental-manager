<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Deposit;

use InvalidArgumentException;
use RentalManager\Kernel\Money\Money;

/**
 * What a settlement does with the held deposit (DOMAIN §12). Unpaid charges come first, in line order: each takes
 * what is owed on it, as far as the deposit still covers. Damage and other lines then take from what is left. The
 * refund is held − Σ lines when that is positive; otherwise nothing is refunded, the shortfall is Σ lines − held,
 * and what the deposit did not cover of an unpaid charge stays open on that charge.
 */
final class SettlementPlan
{
    /**
     * @param list<Money> $applied per line: what the deposit pays towards the line's charge (zero for other lines)
     */
    private function __construct(
        public readonly Money $held,
        public readonly Money $deductions,
        public readonly array $applied,
        public readonly Money $refund,
        public readonly Money $shortfall
    ) {
    }

    /**
     * @param list<Money> $owed per line: its own amount, or what is still owed on its charge
     * @param list<SettlementLineType> $types per line
     */
    public static function of(Money $held, array $types, array $owed): self
    {
        if (count($types) !== count($owed)) {
            throw new InvalidArgumentException('Every line needs its amount.');
        }
        $zero = new Money(0, $held->currency);
        $left = $held->amount > 0 ? $held : $zero;
        $deductions = $zero;
        $applied = [];
        foreach ($types as $index => $type) {
            $amount = $owed[$index];
            $deductions = $deductions->add($amount);
            $take = $zero;
            if ($type === SettlementLineType::UnpaidCharge) {
                $take = $amount->compare($left) < 0 ? $amount : $left;
                $left = $left->sub($take);
            }
            $applied[$index] = $take;
        }
        $net = $held->sub($deductions);
        return new self(
            $held,
            $deductions,
            array_values($applied),
            $net->amount > 0 ? $net : $zero,
            $net->amount < 0 ? new Money(-$net->amount, $held->currency) : $zero
        );
    }
}
