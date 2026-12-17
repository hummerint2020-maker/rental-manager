<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Domain;

use DateTimeImmutable;

/**
 * A System Admin's support access to one account (DOMAIN §17). The owner approves or rejects a pending request;
 * an approved grant runs for its hours from approval and the owner can revoke it at any time. A request nobody
 * decides lapses after MAX_HOURS (docs/QUESTIONS.md, T9.4). State is read from the dates, so no job closes grants.
 */
final class SupportGrant
{
    public const SCOPES = ['read_only', 'read_write'];
    public const MAX_HOURS = 72;
    public const MAX_REASON = 500;

    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly int $accountId,
        public readonly int $adminUserId,
        public readonly string $scope,
        public readonly int $hours,
        public readonly string $reason,
        public readonly string $status,
        public readonly ?DateTimeImmutable $decidedAt,
        public readonly ?DateTimeImmutable $expiresAt,
        public readonly ?DateTimeImmutable $revokedAt,
        public readonly DateTimeImmutable $createdAt
    ) {
    }

    /** pending, active, expired, rejected, revoked or lapsed (a request nobody decided in time). */
    public function state(DateTimeImmutable $now): string
    {
        return match ($this->status) {
            'pending' => $now < $this->createdAt->modify('+' . self::MAX_HOURS . ' hours') ? 'pending' : 'lapsed',
            'approved' => $this->expiresAt !== null && $now < $this->expiresAt ? 'active' : 'expired',
            default => $this->status,
        };
    }

    /** @return array<string, string> field errors, empty when the request is fine */
    public static function check(string $scope, int $hours, string $reason): array
    {
        $errors = [];
        if (!in_array($scope, self::SCOPES, true)) {
            $errors['scope'] = 'invalid';
        }
        if ($hours < 1 || $hours > self::MAX_HOURS) {
            $errors['hours'] = 'out_of_range';
        }
        $reason = trim($reason);
        if ($reason === '') {
            $errors['reason'] = 'required';
        } elseif (mb_strlen($reason, 'UTF-8') > self::MAX_REASON) {
            $errors['reason'] = 'too_long';
        }
        return $errors;
    }
}
