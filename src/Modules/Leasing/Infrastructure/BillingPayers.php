<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Infrastructure;

use RentalManager\Modules\Billing\Api\Payer;
use RentalManager\Modules\Billing\Api\PayerDirectory;
use RentalManager\Modules\Renters\Api\RenterRef;
use RentalManager\Modules\Renters\Api\RenterRegistry;

/** Lets Billing find the renters it records money for, through the Renters API. */
final class BillingPayers implements PayerDirectory
{
    public function __construct(private readonly RenterRegistry $renters)
    {
    }

    public function byPublicId(string $publicId): ?Payer
    {
        return self::payer($this->renters->byPublicId($publicId));
    }

    public function byId(int $renterId): ?Payer
    {
        return self::payer($this->renters->byId($renterId));
    }

    private static function payer(?RenterRef $renter): ?Payer
    {
        return $renter === null ? null : new Payer($renter->id, $renter->publicId, $renter->fullName);
    }
}
