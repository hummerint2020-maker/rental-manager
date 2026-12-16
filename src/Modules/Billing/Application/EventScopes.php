<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Modules\Billing\Domain\Charge;

/**
 * The contracts and units that money events touch, as public ids, so the activity timeline (PLAN T8.4) can file a
 * payment under every unit it paid for.
 */
final class EventScopes
{
    public function __construct(private readonly Parties $parties)
    {
    }

    /**
     * @param list<Charge> $charges
     * @return array{contract_ids: list<string>, unit_ids: list<string>}
     */
    public function ofCharges(array $charges): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn (Charge $charge): ?int => $charge->contractId,
            $charges
        ))));
        $tenancies = $ids === [] ? [] : $this->parties->tenancies($ids);
        $contracts = [];
        $units = [];
        foreach ($tenancies as $tenancy) {
            $contracts[] = $tenancy->contractPublicId;
            if ($tenancy->unitPublicId !== '') {
                $units[] = $tenancy->unitPublicId;
            }
        }
        sort($contracts);
        sort($units);
        return [
            'contract_ids' => array_values(array_unique($contracts)),
            'unit_ids' => array_values(array_unique($units)),
        ];
    }
}
