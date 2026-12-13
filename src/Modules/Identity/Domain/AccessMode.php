<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Domain;

/** Access mode of an account (DOMAIN §3). */
enum AccessMode: string
{
    case Full = 'full';
    case ReadOnly = 'read_only';
    case Blocked = 'blocked';
}
