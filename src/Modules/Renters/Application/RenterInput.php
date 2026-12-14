<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Application;

use RentalManager\Modules\Identity\Api\ContactFormat;
use RentalManager\Modules\Renters\Domain\EmergencyContact;
use RentalManager\Modules\Renters\Domain\RenterDetails;

/**
 * Builds renter details from request values. Contacts are put in sign-in form (Egyptian 01… numbers become
 * +201…); a value that cannot be is kept as typed so validation reports it.
 */
final class RenterInput
{
    /**
     * @param array{party_type: string, full_name: string, mobile: ?string, email: ?string, employer: ?string,
     *     emergency_contact: ?array{name: ?string, mobile: ?string, relation: ?string}} $values
     */
    public static function details(array $values): RenterDetails
    {
        $contact = $values['emergency_contact'];
        if ($contact !== null) {
            $contact = new EmergencyContact(
                self::blank($contact['name']),
                self::mobile($contact['mobile']),
                self::blank($contact['relation'])
            );
            if ($contact->name === null && $contact->mobile === null && $contact->relation === null) {
                $contact = null;
            }
        }
        return new RenterDetails(
            $values['party_type'],
            trim($values['full_name']),
            self::mobile($values['mobile']),
            self::email($values['email']),
            self::blank($values['employer']),
            $contact
        );
    }

    private static function blank(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);
        return $value === '' ? null : $value;
    }

    private static function mobile(?string $value): ?string
    {
        $value = self::blank($value);
        return $value === null ? null : (ContactFormat::mobile($value) ?? $value);
    }

    private static function email(?string $value): ?string
    {
        $value = self::blank($value);
        return $value === null ? null : (ContactFormat::email($value) ?? $value);
    }
}
