<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Ledger;

use RentalManager\Kernel\Money\Money;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\ChargeStatus;

/**
 * The default split of a payment (DOMAIN §9, §10): oldest due date first, then the older charge, each open charge
 * filled before the next, until the money runs out. Whatever is left over stays on the transaction as credit.
 */
final class FifoAllocator
{
    /**
     * @param list<Charge> $charges
     * @return list<AllocationLine>
     */
    public static function lines(Money $available, array $charges): array
    {
        $open = array_values(array_filter(
            $charges,
            static fn (Charge $charge): bool => $charge->status() === ChargeStatus::Open
                && $charge->amount()->currency === $available->currency
                && $charge->remaining()->amount > 0
        ));
        usort(
            $open,
            static fn (Charge $a, Charge $b): int => [$a->dueDate->value, $a->id] <=> [$b->dueDate->value, $b->id]
        );
        $lines = [];
        $left = $available->amount;
        foreach ($open as $charge) {
            if ($left <= 0) {
                break;
            }
            $take = min($left, $charge->remaining()->amount);
            $lines[] = new AllocationLine($charge->id, new Money($take, $available->currency));
            $left -= $take;
        }
        return $lines;
    }
}
