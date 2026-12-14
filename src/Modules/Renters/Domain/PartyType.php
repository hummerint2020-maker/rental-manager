<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Domain;

/** DOMAIN glossary: a renter is a person or a company. */
enum PartyType: string
{
    case Individual = 'individual';
    case Company = 'company';
}
