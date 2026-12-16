<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Jobs\DailyJob;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * Daily job (DOMAIN §13): every open contract rent charge past its due date and grace days gets one late fee
 * charge under its contract's late fee terms. The unique (source charge, stage) key keeps it to one, so a second
 * run, or two runs at once, add nothing more.
 */
final class LateFees implements DailyJob
{
    private const PAGE = 100;

    public function __construct(
        private readonly ChargeStore $charges,
        private readonly ChargeLedger $ledger,
        private readonly LateFeeTerms $terms,
        private readonly AccountRules $rules,
        private readonly EventRecorder $events,
        private readonly UnitOfWork $work
    ) {
    }

    public function run(LocalDate $today): void
    {
        $rules = $this->rules->current();
        $after = 0;
        do {
            $page = $this->charges->withoutLateFee($today, $after, self::PAGE);
            $terms = $this->terms->of(array_values(array_unique(array_map(
                static fn (Charge $charge): int => (int) $charge->contractId,
                $page
            ))));
            foreach ($page as $charge) {
                $after = $charge->id;
                $fee = ($terms[(int) $charge->contractId] ?? null)
                    ?->fee($charge->amount(), $rules->roundingMode, $rules->roundingUnit);
                if ($fee === null) {
                    continue;
                }
                try {
                    $this->work->run(function () use ($charge, $fee, $today): void {
                        $added = $this->ledger->addLateFee($charge, $fee, $today);
                        $this->events->record('charge.late_fee_added', [
                            'charge_id' => $added->publicId,
                            'source_charge_id' => $charge->publicId,
                            'renter_ref' => $charge->renterId,
                            'amount' => $fee->amount,
                            'currency' => $fee->currency,
                        ]);
                    });
                } catch (Conflict) {
                    // Another run added it first.
                    continue;
                }
            }
        } while (count($page) === self::PAGE);
    }
}
