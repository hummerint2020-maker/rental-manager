<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Domain;

use DateTimeImmutable;

/** A user's current one-time sign-in code (PLAN T12.4), as stored: a keyed hash, never the code. */
final class SignInCode
{
    public const LENGTH = 6;
    public const TTL_MINUTES = 10;
    public const MAX_ATTEMPTS = 5;

    public function __construct(
        public readonly int $id,
        public readonly int $userId,
        public readonly string $hash,
        public readonly int $attempts,
        public readonly DateTimeImmutable $expiresAt,
        public readonly ?DateTimeImmutable $usedAt
    ) {
    }

    /** Unused, unexpired and with tries left. */
    public function usable(DateTimeImmutable $now): bool
    {
        return $this->usedAt === null && $now < $this->expiresAt && $this->attempts < self::MAX_ATTEMPTS;
    }

    public static function wellFormed(string $code): bool
    {
        return preg_match('/^\d{' . self::LENGTH . '}$/D', $code) === 1;
    }
}
