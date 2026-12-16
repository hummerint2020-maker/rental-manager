<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Domain;

/**
 * The emails a member may turn off (DOMAIN §19, PLAN T8.1). Invitations and password resets always go; staff get
 * the overdue rent digest; renters get word of their payment reports being approved, rejected or questioned.
 */
final class EmailKinds
{
    public const OVERDUE_DIGEST = 'overdue_digest';
    public const PAYMENT_UPDATES = 'payment_updates';

    /** @return list<string> */
    public static function forRole(string $role): array
    {
        return match ($role) {
            'owner', 'manager' => [self::OVERDUE_DIGEST],
            'renter' => [self::PAYMENT_UPDATES],
            default => [],
        };
    }
}
