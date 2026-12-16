<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Domain;

/** How an expense was paid; the same methods money is received by. */
enum ExpenseMethod: string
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
