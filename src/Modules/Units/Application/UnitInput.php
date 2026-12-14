<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Application;

use RentalManager\Modules\Units\Domain\UnitDetails;

final class UnitInput
{
    /** @param array{name: string, type: string, availability_flag: string, address: ?string, notes: ?string} $values */
    public static function details(array $values): UnitDetails
    {
        return new UnitDetails(
            $values['name'],
            $values['type'],
            $values['availability_flag'],
            $values['address'],
            $values['notes']
        );
    }
}
