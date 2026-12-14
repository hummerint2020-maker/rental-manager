<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

/** What a charge is for (DOMAIN §1, §6, §8, §13). */
enum ChargeType: string
{
    case Rent = 'rent';
    case Deposit = 'deposit';
    case Utility = 'utility';
    case Maintenance = 'maintenance';
    case LateFee = 'late_fee';
    case Other = 'other';
    case OpeningBalance = 'opening_balance';

    /** Types added one by one; rent and deposits come from the schedule, late fees from the daily job. */
    public function addable(): bool
    {
        return in_array($this, [self::Utility, self::Maintenance, self::Other, self::OpeningBalance], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
