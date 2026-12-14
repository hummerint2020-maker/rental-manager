<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use RentalManager\Modules\Billing\Api\ContractChargeLinks;
use RentalManager\Modules\Billing\Api\ContractOpening;
use RentalManager\Modules\Billing\Api\OpeningArrear;
use RentalManager\Modules\Billing\Api\OpeningBalances;
use RentalManager\Modules\Billing\Application\Openings;
use RentalManager\Modules\Billing\Domain\ChargeDraft;
use RentalManager\Modules\Billing\Domain\ChargeType;

/** Maps the OpeningBalances Api onto the openings service. */
final class ContractOpenings implements OpeningBalances
{
    public function __construct(private readonly Openings $openings)
    {
    }

    public function record(ContractChargeLinks $links, ContractOpening $opening): void
    {
        $this->openings->record(
            $links->contractId,
            $links->renterId,
            $opening->asOf,
            array_map(static fn (OpeningArrear $arrear): ChargeDraft => new ChargeDraft(
                ChargeType::OpeningBalance,
                $links->renterId,
                $links->contractId,
                $links->unitId,
                null,
                null,
                $arrear->dueDate,
                $arrear->amount,
                $links->graceDays,
                $arrear->description
            ), $opening->arrears),
            $opening->depositHeld,
            $opening->credit
        );
    }
}
