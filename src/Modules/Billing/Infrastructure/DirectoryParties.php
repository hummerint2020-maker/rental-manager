<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use RentalManager\Modules\Billing\Api\Payer;
use RentalManager\Modules\Billing\Api\PayerDirectory;
use RentalManager\Modules\Billing\Application\Parties;
use RentalManager\Modules\Billing\Domain\Party;

/** Reads renters through the directory Leasing provides. */
final class DirectoryParties implements Parties
{
    public function __construct(private readonly PayerDirectory $directory)
    {
    }

    public function find(string $publicId): ?Party
    {
        return self::party($this->directory->byPublicId($publicId));
    }

    public function byId(int $renterId): ?Party
    {
        return self::party($this->directory->byId($renterId));
    }

    private static function party(?Payer $payer): ?Party
    {
        return $payer === null ? null : new Party($payer->id, $payer->publicId, $payer->fullName);
    }
}
