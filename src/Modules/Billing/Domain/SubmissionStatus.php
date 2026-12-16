<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

/** Where a renter's payment submission stands (DOMAIN §9). */
enum SubmissionStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case ClarificationRequested = 'clarification_requested';
    case Withdrawn = 'withdrawn';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }

    /** Staff have not decided yet, so the money is not on the books. */
    public function open(): bool
    {
        return $this === self::Pending || $this === self::ClarificationRequested;
    }
}
