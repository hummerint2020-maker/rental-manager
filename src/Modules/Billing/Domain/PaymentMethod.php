<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

/** How a renter paid (DOMAIN §9). */
enum PaymentMethod: string
{
    case Instapay = 'instapay';
    case BankTransfer = 'bank_transfer';
    case Wallet = 'wallet';
    case Cash = 'cash';
    case Other = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $method): string => $method->value, self::cases());
    }
}
