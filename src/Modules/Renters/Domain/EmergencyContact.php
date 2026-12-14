<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Domain;

/** Someone to call about the renter. A name or a mobile number is needed; the relation is free text. */
final class EmergencyContact
{
    public const NAME_MAX = 190;
    public const RELATION_MAX = 64;

    public function __construct(
        public readonly ?string $name,
        public readonly ?string $mobile,
        public readonly ?string $relation
    ) {
    }

    /** @return array<string, string> keyed emergency_contact.<field> */
    public function errors(): array
    {
        $errors = [];
        if ($this->name === null && $this->mobile === null) {
            $errors['emergency_contact.name'] = 'required';
        }
        if ($this->name !== null && mb_strlen($this->name, 'UTF-8') > self::NAME_MAX) {
            $errors['emergency_contact.name'] = 'too_long';
        }
        if ($this->mobile !== null && !RenterDetails::validMobile($this->mobile)) {
            $errors['emergency_contact.mobile'] = 'invalid';
        }
        if ($this->relation !== null && mb_strlen($this->relation, 'UTF-8') > self::RELATION_MAX) {
            $errors['emergency_contact.relation'] = 'too_long';
        }
        return $errors;
    }

    /** @return array{name: ?string, mobile: ?string, relation: ?string} */
    public function toArray(): array
    {
        return ['name' => $this->name, 'mobile' => $this->mobile, 'relation' => $this->relation];
    }
}
