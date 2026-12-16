<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Application;

use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Jobs\DailyJob;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Time\LocalDate;

/**
 * Daily job (PLAN T8.3, DOMAIN §19): an active contract that ends in 60 or 30 days records `contract.expiring`,
 * and one whose end date was yesterday and is still not closed records `contract.expired`. Notifications drop a
 * repeat for the same member, contract and day, so a second run on the same day notifies nobody twice.
 */
final class ContractReminders implements DailyJob
{
    /** Days before the end date when the owner and renter are reminded. */
    public const EXPIRING_DAYS = [60, 30];

    public function __construct(
        private readonly ContractStore $contracts,
        private readonly EventRecorder $events,
        private readonly UnitOfWork $work
    ) {
    }

    public function run(LocalDate $today): void
    {
        $expired = $today->addDays(-1);
        $dates = array_map(static fn (int $days): LocalDate => $today->addDays($days), self::EXPIRING_DAYS);
        $dates[] = $expired;
        $this->work->run(function () use ($today, $expired, $dates): void {
            foreach ($this->contracts->activeEndingOn($dates) as $contract) {
                $terms = $contract->terms();
                $ended = $terms->endDate->compare($expired) === 0;
                $this->events->record($ended ? 'contract.expired' : 'contract.expiring', [
                    'contract_id' => $contract->publicId,
                    'renter_ref' => $terms->renterId,
                    'end_date' => $terms->endDate->value,
                    'days' => $ended ? 0 : $today->daysUntil($terms->endDate),
                ]);
            }
        });
    }
}
