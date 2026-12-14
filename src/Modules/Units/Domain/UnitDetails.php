<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Domain;

/** The editable fields of a unit. errors() returns field => reason for every invalid value. */
final class UnitDetails
{
    public const NAME_MAX = 190;
    public const ADDRESS_MAX = 500;
    public const NOTES_MAX = 2000;

    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $availabilityFlag,
        public readonly ?string $address,
        public readonly ?string $notes
    ) {
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        $errors = [];
        $name = mb_strlen($this->name, 'UTF-8');
        if ($name === 0) {
            $errors['name'] = 'required';
        } elseif ($name > self::NAME_MAX) {
            $errors['name'] = 'too_long';
        }
        if (UnitType::tryFrom($this->type) === null) {
            $errors['type'] = 'not_allowed';
        }
        if (AvailabilityFlag::tryFrom($this->availabilityFlag) === null) {
            $errors['availability_flag'] = 'not_allowed';
        }
        if ($this->address !== null && mb_strlen($this->address, 'UTF-8') > self::ADDRESS_MAX) {
            $errors['address'] = 'too_long';
        }
        if ($this->notes !== null && mb_strlen($this->notes, 'UTF-8') > self::NOTES_MAX) {
            $errors['notes'] = 'too_long';
        }
        return $errors;
    }

    /** @return array{name: string, type: string, availability_flag: string, address: ?string, notes: ?string} */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->type,
            'availability_flag' => $this->availabilityFlag,
            'address' => $this->address,
            'notes' => $this->notes,
        ];
    }
}
