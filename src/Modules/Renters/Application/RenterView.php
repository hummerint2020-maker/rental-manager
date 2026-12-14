<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Application;

use DateTimeInterface;
use RentalManager\Modules\Renters\Domain\Renter;

/** API shape of a renter. The id number appears only as its last four characters (PLAN T3.3). */
final class RenterView
{
    /** @return array<string, mixed> */
    public static function staff(Renter $renter, string $portal): array
    {
        return self::own($renter) + [
            'portal' => $portal,
            'archived_at' => $renter->archivedAt?->format(DateTimeInterface::ATOM),
            'created_at' => $renter->createdAt->format(DateTimeInterface::ATOM),
            'updated_at' => $renter->updatedAt->format(DateTimeInterface::ATOM),
        ];
    }

    /** @return array<string, mixed> what a renter sees of their own record */
    public static function own(Renter $renter): array
    {
        return ['id' => $renter->publicId] + $renter->details->toArray() + [
            'id_number_last4' => $renter->idNumberLast4,
        ];
    }
}
