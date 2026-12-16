<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Domain;

use DateTimeImmutable;

/**
 * DOMAIN §3: suspended or closed accounts are blocked; trial and active accounts have full access until their end
 * date; a paid period that has ended, or a past_due subscription, keeps full access with a warning for the grace
 * days after the period end, then turns read-only; expired and cancelled are read-only. The stored status is not
 * rewritten when a date passes; the mode follows from the dates on every request.
 */
final class AccessPolicy
{
    public const FULL = 'full';
    public const READ_ONLY = 'read_only';
    public const BLOCKED = 'blocked';

    /**
     * @param ?array{status: string, trial_ends_at: ?DateTimeImmutable, current_period_end: ?DateTimeImmutable} $sub
     * @return array{mode: string, banner: ?array{kind: string, ends_at: ?DateTimeImmutable}}
     */
    public static function evaluate(
        string $adminStatus,
        ?array $sub,
        int $graceDays,
        DateTimeImmutable $now
    ): array {
        if ($adminStatus !== 'active') {
            return ['mode' => self::BLOCKED, 'banner' => ['kind' => 'blocked', 'ends_at' => null]];
        }
        if ($sub === null) {
            return self::readOnly();
        }
        $status = $sub['status'];
        if ($status === 'trial') {
            $ends = $sub['trial_ends_at'];
            if ($ends === null || $now < $ends) {
                return ['mode' => self::FULL, 'banner' => ['kind' => 'trial', 'ends_at' => $ends]];
            }
            return self::readOnly();
        }
        $end = $sub['current_period_end'];
        if ($status === 'active' && ($end === null || $now < $end)) {
            return ['mode' => self::FULL, 'banner' => null];
        }
        if (($status === 'active' || $status === 'past_due') && $end !== null) {
            $graceEnds = $end->modify('+' . max(0, $graceDays) . ' days');
            if ($now < $graceEnds) {
                return ['mode' => self::FULL, 'banner' => ['kind' => 'past_due', 'ends_at' => $graceEnds]];
            }
        }
        return self::readOnly();
    }

    /** @return array{mode: string, banner: array{kind: string, ends_at: ?DateTimeImmutable}} */
    private static function readOnly(): array
    {
        return ['mode' => self::READ_ONLY, 'banner' => ['kind' => 'read_only', 'ends_at' => null]];
    }
}
