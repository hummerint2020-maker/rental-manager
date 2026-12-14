<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

/** A posted transaction counts; a reversed one is kept for the record and counts for nothing (DOMAIN §11). */
enum TransactionStatus: string
{
    case Posted = 'posted';
    case Reversed = 'reversed';
}
