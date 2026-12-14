<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Domain;

/** List filters (PLAN T3.2). $flag narrows the stored flag; derived statuses become id lists in ListUnits. */
final class UnitFilter
{
    public function __construct(
        public readonly ?string $type = null,
        public readonly ?string $flag = null,
        public readonly bool $archived = false,
        public readonly ?string $search = null
    ) {
    }
}
