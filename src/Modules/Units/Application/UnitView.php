<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Application;

use DateTimeInterface;
use RentalManager\Modules\Units\Domain\Unit;

/** API shape of a unit. Renters see only what identifies their own unit. */
final class UnitView
{
    /** @return array<string, mixed> */
    public static function staff(Unit $unit, string $status): array
    {
        return [
            'id' => $unit->publicId,
            'name' => $unit->details->name,
            'type' => $unit->details->type,
            'status' => $status,
            'availability_flag' => $unit->details->availabilityFlag,
            'address' => $unit->details->address,
            'notes' => $unit->details->notes,
            'archived_at' => $unit->archivedAt?->format(DateTimeInterface::ATOM),
            'created_at' => $unit->createdAt->format(DateTimeInterface::ATOM),
            'updated_at' => $unit->updatedAt->format(DateTimeInterface::ATOM),
        ];
    }

    /** @return array<string, mixed> */
    public static function renter(Unit $unit): array
    {
        return [
            'id' => $unit->publicId,
            'name' => $unit->details->name,
            'type' => $unit->details->type,
            'address' => $unit->details->address,
        ];
    }
}
