<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

enum ReceiptStatus: string
{
    case Issued = 'issued';
    case Voided = 'voided';
}
