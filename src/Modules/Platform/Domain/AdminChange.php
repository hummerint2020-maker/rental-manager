<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Checks a System Admin's change to an account (DOMAIN §16): every change needs a reason; dates are calendar days
 * that end at 23:59:59 UTC and must not have ended yet. Each method returns field errors, empty when the input is fine.
 */
final class AdminChange
{
    public const MAX_REASON = 500;
    public const MAX_VALUE = 1000000;

    /** @return array<string, string> */
    public static function reason(string $reason): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            return ['reason' => 'required'];
        }
        return mb_strlen($reason, 'UTF-8') > self::MAX_REASON ? ['reason' => 'too_long'] : [];
    }

    /** The end of a calendar day in UTC, or null when the text is not a date. */
    public static function endOfDay(string $date): ?DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) !== 1) {
            return null;
        }
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
        if ($day === false || $day->format('Y-m-d') !== $date) {
            return null;
        }
        return $day->setTime(23, 59, 59);
    }

    /** @return array<string, string> */
    public static function futureDay(string $field, string $date, DateTimeImmutable $now, bool $optional): array
    {
        if ($date === '' && $optional) {
            return [];
        }
        $end = self::endOfDay($date);
        if ($end === null) {
            return [$field => 'invalid'];
        }
        return $end <= $now ? [$field => 'not_in_future'] : [];
    }

    /** @return array<string, string> */
    public static function override(string $key, string $value): array
    {
        $errors = [];
        if (!array_key_exists($key, EntitlementResolver::KEYS)) {
            $errors['key'] = 'unknown';
        }
        if (preg_match('/^\d{1,7}$/D', $value) !== 1 || (int) $value > self::MAX_VALUE) {
            $errors['value'] = 'invalid';
        } elseif (
            ($errors['key'] ?? null) === null && EntitlementResolver::KEYS[$key] === EntitlementResolver::FLAG
            && (int) $value > 1
        ) {
            $errors['value'] = 'flag_is_0_or_1';
        }
        return $errors;
    }
}
