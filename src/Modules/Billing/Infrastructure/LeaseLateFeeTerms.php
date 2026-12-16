<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use RentalManager\Modules\Billing\Api\Lease;
use RentalManager\Modules\Billing\Api\PayerDirectory;
use RentalManager\Modules\Billing\Application\LateFeeTerms;
use RentalManager\Modules\Billing\Domain\LateFeeRule;

/** Reads late fee terms from the contracts Leasing lends Billing through the payer directory. */
final class LeaseLateFeeTerms implements LateFeeTerms
{
    public function __construct(private readonly PayerDirectory $directory)
    {
    }

    public function of(array $contractIds): array
    {
        if ($contractIds === []) {
            return [];
        }
        return array_map(
            static fn (Lease $lease): LateFeeRule => new LateFeeRule($lease->lateFeeType, $lease->lateFeeValue),
            $this->directory->leases($contractIds)
        );
    }
}
