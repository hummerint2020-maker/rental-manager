<?php

declare(strict_types=1);

namespace RentalManager\Modules\Activity\Domain;

/** The timelines an activity entry can sit on: a unit, a renter or a contract, by public id. */
final class ActivityScope
{
    public const UNIT = 'unit';
    public const RENTER = 'renter';
    public const CONTRACT = 'contract';
    public const ALL = [self::UNIT, self::RENTER, self::CONTRACT];

    public static function isPublicId(string $id): bool
    {
        return preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/D', $id) === 1;
    }
}
