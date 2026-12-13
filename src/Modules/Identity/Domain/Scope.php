<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Domain;

/** How far a role's permission reaches: nowhere, the whole account, or only the renter's own rows. */
enum Scope: string
{
    case None = 'none';
    case Account = 'account';
    case Own = 'own';
}
