<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Domain;

/**
 * The editable, non-secret fields of a renter. Mobile numbers and emails arrive already in sign-in form
 * (E.164, lower-case email), so a renter's contact can become their portal login unchanged.
 */
final class RenterDetails
{
    public const NAME_MAX = 190;
    public const EMAIL_MAX = 190;
    public const EMPLOYER_MAX = 190;

    public function __construct(
        public readonly string $partyType,
        public readonly string $fullName,
        public readonly ?string $mobile,
        public readonly ?string $email,
        public readonly ?string $employer,
        public readonly ?EmergencyContact $emergencyContact
    ) {
    }

    public static function validMobile(string $mobile): bool
    {
        return preg_match('/^\+[1-9]\d{7,14}$/D', $mobile) === 1;
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        $errors = [];
        if (PartyType::tryFrom($this->partyType) === null) {
            $errors['party_type'] = 'not_allowed';
        }
        $name = mb_strlen($this->fullName, 'UTF-8');
        if ($name === 0) {
            $errors['full_name'] = 'required';
        } elseif ($name > self::NAME_MAX) {
            $errors['full_name'] = 'too_long';
        }
        if ($this->mobile !== null && !self::validMobile($this->mobile)) {
            $errors['mobile'] = 'invalid';
        }
        if (
            $this->email !== null
            && (strlen($this->email) > self::EMAIL_MAX || filter_var($this->email, FILTER_VALIDATE_EMAIL) === false)
        ) {
            $errors['email'] = 'invalid';
        }
        if ($this->employer !== null && mb_strlen($this->employer, 'UTF-8') > self::EMPLOYER_MAX) {
            $errors['employer'] = 'too_long';
        }
        return $errors + ($this->emergencyContact?->errors() ?? []);
    }

    /**
     * @return array{party_type: string, full_name: string, mobile: ?string, email: ?string, employer: ?string,
     *     emergency_contact: ?array{name: ?string, mobile: ?string, relation: ?string}}
     */
    public function toArray(): array
    {
        return [
            'party_type' => $this->partyType,
            'full_name' => $this->fullName,
            'mobile' => $this->mobile,
            'email' => $this->email,
            'employer' => $this->employer,
            'emergency_contact' => $this->emergencyContact?->toArray(),
        ];
    }
}
