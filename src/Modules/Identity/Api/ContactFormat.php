<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

use RentalManager\Modules\Identity\Domain\LoginIdentifier;

/**
 * The email and mobile formats used for sign-in (DOMAIN §4), so contact details stored elsewhere (a renter's
 * profile) can later become login identifiers unchanged. Each returns null for a value that is not valid.
 */
final class ContactFormat
{
    public static function email(string $raw): ?string
    {
        return LoginIdentifier::email($raw);
    }

    public static function mobile(string $raw): ?string
    {
        return LoginIdentifier::mobile($raw);
    }
}
