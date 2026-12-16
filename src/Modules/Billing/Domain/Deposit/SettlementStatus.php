<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Deposit;

/**
 * Where a deposit settlement stands (DOMAIN §12). A draft can change; a finalized one never does. A correction
 * reverses a finalized settlement's transactions, which leaves it `reversed` and frees the contract for a new one.
 */
enum SettlementStatus: string
{
    case Draft = 'draft';
    case Finalized = 'finalized';
    case Reversed = 'reversed';
}
