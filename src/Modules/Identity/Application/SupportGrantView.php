<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use DateTimeImmutable;
use DateTimeInterface;
use RentalManager\Modules\Identity\Domain\SupportGrant;

final class SupportGrantView
{
    /** @return array<string, mixed> */
    public static function of(SupportGrant $grant, DateTimeImmutable $now, string $requestedBy): array
    {
        $time = static fn (?DateTimeImmutable $at): ?string => $at?->format(DateTimeInterface::ATOM);
        return [
            'id' => $grant->publicId,
            'scope' => $grant->scope,
            'hours' => $grant->hours,
            'reason' => $grant->reason,
            'state' => $grant->state($now),
            'requested_by' => $requestedBy,
            'requested_at' => $time($grant->createdAt),
            'decided_at' => $time($grant->decidedAt),
            'expires_at' => $time($grant->expiresAt),
            'revoked_at' => $time($grant->revokedAt),
        ];
    }
}
