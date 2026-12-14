<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Domain;

/** Upload, then attach (DOMAIN §15). Pending documents older than a day are removed by the sweep. */
enum DocumentStatus: string
{
    case Pending = 'pending';
    case Attached = 'attached';
}
