<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Domain;

/** DOMAIN §1 glossary: apartment, villa, chalet, shop, office, other. */
enum UnitType: string
{
    case Apartment = 'apartment';
    case Villa = 'villa';
    case Chalet = 'chalet';
    case Shop = 'shop';
    case Office = 'office';
    case Other = 'other';
}
