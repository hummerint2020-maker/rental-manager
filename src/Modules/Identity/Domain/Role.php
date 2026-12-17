<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Domain;

/** Account roles from DOMAIN §2, ranked owner > manager > accountant > renter. */
enum Role: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Accountant = 'accountant';
    case Renter = 'renter';

    /** A user cannot grant a role higher than their own (DOMAIN §2). */
    public function canGrant(self $role): bool
    {
        return $role->rank() <= $this->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::Owner => 4,
            self::Manager => 3,
            self::Accountant => 2,
            self::Renter => 1,
        };
    }
}
