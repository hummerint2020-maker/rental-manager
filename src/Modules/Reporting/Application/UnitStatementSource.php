<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Application;

use RentalManager\Kernel\Time\LocalDate;

/** Read-only rows for one unit's yearly statement (PLAN T10.3), scoped to the context's account. */
interface UnitStatementSource
{
    /**
     * The unit, archived or not, or null when the account has no unit with that public id.
     *
     * @return array{id: int, public_id: string, name: string}|null
     */
    public function unit(string $publicId): ?array;

    /** @return array<string, int> what fell due on the unit's charges, by YYYY-MM (same rule as the dashboard) */
    public function expectedByMonth(int $unitId, LocalDate $from, LocalDate $to, string $currency): array;

    /** @return array<string, int> what was paid toward the unit's charges, by YYYY-MM of the received date */
    public function collectedByMonth(int $unitId, LocalDate $from, LocalDate $to, string $currency): array;

    /** @return array<string, int> expenses on the unit not deleted (archived ones count), by YYYY-MM of spent_on */
    public function expensesByMonth(int $unitId, LocalDate $from, LocalDate $to, string $currency): array;

    /**
     * Periods the unit was let in the range: contracts that were activated (active, ended or terminated), from their
     * start to their termination date or, failing that, their end date.
     *
     * @return list<array{start: string, end: string}>
     */
    public function lettings(int $unitId, LocalDate $from, LocalDate $to): array;
}
