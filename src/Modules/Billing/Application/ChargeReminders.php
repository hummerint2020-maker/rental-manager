<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Jobs\DailyJob;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\ChargeType;

/**
 * Daily job (DOMAIN §19): open rent charges due in three days or today, and those whose first overdue day is
 * today, each record an event for the renter's reminder; the charges that became overdue today also make one
 * `charges.overdue_digest` for the owner and managers. Notifications drop a repeat for the same member, entity and
 * day, so a second run on the same day reminds nobody twice.
 */
final class ChargeReminders implements DailyJob
{
    public const DUE_SOON_DAYS = 3;

    public function __construct(
        private readonly ChargeStore $charges,
        private readonly EventRecorder $events,
        private readonly UnitOfWork $work
    ) {
    }

    public function run(LocalDate $today): void
    {
        $rent = ChargeType::Rent->value;
        $soon = $this->charges->dueOn($rent, $today->addDays(self::DUE_SOON_DAYS));
        $due = $this->charges->dueOn($rent, $today);
        $overdue = $this->charges->overdueFrom($rent, $today);
        $this->work->run(function () use ($soon, $due, $overdue, $today): void {
            $groups = ['charge.due_soon' => $soon, 'charge.due_today' => $due, 'charge.overdue' => $overdue];
            foreach ($groups as $name => $list) {
                foreach ($list as $charge) {
                    $this->events->record($name, self::payload($charge));
                }
            }
            if ($overdue !== []) {
                $this->events->record('charges.overdue_digest', [
                    'date' => $today->value,
                    'count' => count($overdue),
                ]);
            }
        });
    }

    /** @return array<string, int|string> */
    private static function payload(Charge $charge): array
    {
        $remaining = $charge->remaining();
        return [
            'charge_id' => $charge->publicId,
            'renter_ref' => $charge->renterId,
            'due_date' => $charge->dueDate->value,
            'amount' => $remaining->amount,
            'currency' => $remaining->currency,
        ];
    }
}
