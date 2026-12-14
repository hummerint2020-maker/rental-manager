<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Domain;

/** Stored contract status (DOMAIN §6). */
enum ContractStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Ended = 'ended';
    case Terminated = 'terminated';
    case Discarded = 'discarded';
}
