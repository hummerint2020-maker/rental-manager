<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use RentalManager\Modules\Billing\Api\Payer;
use RentalManager\Modules\Billing\Api\PayerDirectory;
use RentalManager\Modules\Billing\Application\Parties;
use RentalManager\Modules\Billing\Domain\Party;
use RentalManager\Modules\Billing\Domain\Tenancy;

/** Reads renters, contracts and units through the directory Leasing provides. */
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

    public function byIds(array $renterIds): array
    {
        $parties = [];
        foreach ($this->directory->byIds($renterIds) as $id => $payer) {
            $parties[$id] = new Party($payer->id, $payer->publicId, $payer->fullName);
        }
        return $parties;
    }

    public function tenancies(array $contractIds): array
    {
        $tenancies = [];
        foreach ($this->directory->leases($contractIds) as $id => $lease) {
            $tenancies[$id] = new Tenancy(
                $lease->contractId,
                $lease->contractPublicId,
                $lease->unitName,
                $lease->renterId,
                $lease->unitId,
                $lease->status,
                $lease->graceDays,
                $lease->unitPublicId
            );
        }
        return $tenancies;
    }

    public function tenancy(string $contractPublicId): ?Tenancy
    {
        $lease = $this->directory->lease($contractPublicId);
        return $lease === null ? null : new Tenancy(
            $lease->contractId,
            $lease->contractPublicId,
            $lease->unitName,
            $lease->renterId,
            $lease->unitId,
            $lease->status,
            $lease->graceDays,
            $lease->unitPublicId
        );
    }

    private static function party(?Payer $payer): ?Party
    {
        return $payer === null ? null : new Party($payer->id, $payer->publicId, $payer->fullName);
    }
}
