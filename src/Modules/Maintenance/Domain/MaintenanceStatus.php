<?php

declare(strict_types=1);

namespace RentalManager\Modules\Maintenance\Domain;

/** DOMAIN §14: open → assigned → in_progress → resolved → closed; open or assigned → cancelled. */
enum MaintenanceStatus: string
{
    case Open = 'open';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function canMoveTo(self $next): bool
    {
        return match ($next) {
            self::Assigned => in_array($this, [self::Open, self::Assigned], true),
            self::InProgress => $this === self::Assigned,
            self::Resolved => $this === self::InProgress,
            self::Closed => $this === self::Resolved,
            self::Cancelled => in_array($this, [self::Open, self::Assigned], true),
            self::Open => false,
        };
    }

    /** Closed and cancelled requests take no more notes or photos. */
    public function finished(): bool
    {
        return in_array($this, [self::Closed, self::Cancelled], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
