<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Domain;

/**
 * Who bears an expense (DOMAIN §14). `renter` bills it to the renter of the unit's active contract; `shared`
 * records only the owner's part (MVP), so it is kept like `owner`.
 */
enum Responsibility: string
{
    case Owner = 'owner';
    case Renter = 'renter';
    case Shared = 'shared';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $value): string => $value->value, self::cases());
    }
}
