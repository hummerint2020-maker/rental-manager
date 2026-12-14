<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

/** Whether money came in from the renter or went out to them (DOMAIN §10). */
enum TransactionDirection: string
{
    case In = 'in';
    case Out = 'out';
}
