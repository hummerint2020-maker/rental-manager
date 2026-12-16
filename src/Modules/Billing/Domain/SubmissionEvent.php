<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

use DateTimeImmutable;

/** One entry of a submission's history (DOMAIN §9). */
final class SubmissionEvent
{
    /** @param array<string, mixed> $snapshot the fields the action set or changed */
    public function __construct(
        public readonly int $id,
        public readonly int $submissionId,
        public readonly ?int $actorId,
        public readonly string $actorRole,
        public readonly string $action,
        public readonly ?string $reasonCode,
        public readonly ?string $note,
        public readonly array $snapshot,
        public readonly DateTimeImmutable $createdAt
    ) {
    }
}
