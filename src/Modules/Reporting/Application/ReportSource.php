<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Application;

use RentalManager\Kernel\Time\LocalDate;

/**
 * Read-only rows for the MVP reports (PLAN T10.2), scoped to the context's account. Renter and unit filters take
 * internal ids that `renterId()` and `unitId()` found in the same account.
 */
interface ReportSource
{
    /** The renter's internal id, or null when the account has no renter with that public id. */
    public function renterId(string $publicId): ?int;

    /** The unit's internal id, or null when the account has no unit with that public id. */
    public function unitId(string $publicId): ?int;

    /**
     * Open charges past their due date and grace days, most overdue first.
     *
     * @return list<array{id: string, type: string, description: ?string, due_date: string, grace_days: int,
     *     amount: int, remaining: int, renter_id: string, renter_name: string, unit_id: ?string, unit_name: ?string}>
     */
    public function overdue(LocalDate $today, string $currency, ?int $renterId, ?int $unitId): array;

    /**
     * @return array<string, int> by YYYY-MM
     */
    public function expectedByMonth(LocalDate $from, LocalDate $to, string $currency): array;

    /**
     * @return array<string, int> by YYYY-MM
     */
    public function collectedByMonth(LocalDate $from, LocalDate $to, string $currency): array;

    /**
     * Receipts received in the range, by receipt number.
     *
     * @return list<array{id: string, number: string, status: string, received_on: string, amount: int,
     *     voided_at: ?string, void_reason: ?string, renter_id: string, renter_name: string}>
     */
    public function receipts(LocalDate $from, LocalDate $to, string $currency, ?string $status, ?int $renterId): array;

    /**
     * What each contract's deposit charges received (allocations not reversed) less what was drawn from them
     * (deposit applications and refunds), before transfers between renewals.
     *
     * @return array<int, int> by contract id
     */
    public function depositBalances(string $currency): array;

    /**
     * Deposit transfers between renewals.
     *
     * @return array<int, int> to-contract id by from-contract id
     */
    public function depositTransfers(): array;

    /**
     * The contracts with their renter, unit and live deposit settlement, if any.
     *
     * @param list<int> $contractIds
     * @return array<int, array{id: string, status: string, start_date: string, end_date: string,
     *     termination_date: ?string, renter_id: string, renter_name: string, unit_id: string, unit_name: string,
     *     settlement_id: ?string, settlement_status: ?string}>
     */
    public function contracts(array $contractIds): array;
}
