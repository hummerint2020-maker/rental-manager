<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Deposit;

/** A deduction from a deposit (DOMAIN §12). */
enum SettlementLineType: string
{
    case Damage = 'damage';
    case UnpaidCharge = 'unpaid_charge';
    case Other = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
