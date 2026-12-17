<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Application;

use RentalManager\Kernel\Time\LocalDate;

/**
 * Read-only figures for the owner's dashboard (PLAN T10.1), all scoped to the context's account and to the
 * account currency. Each method is one query, so the dashboard's cost does not grow with the account's size.
 */
interface DashboardSource
{
    /**
     * Counts and totals as of `$today`; contracts ending by `$soon` count as expiring.
     *
     * @return array{units_total: int, units_rented: int, pending_submissions: int, open_maintenance: int,
     *     expiring: int, expired_open: int, overdue_count: int, overdue_amount: int, held_deposits: int}
     */
    public function counts(LocalDate $today, LocalDate $soon, string $currency): array;

    /**
     * What fell due per month (YYYY-MM), deposits and cancelled or waived amounts left out.
     *
     * @return array<string, int>
     */
    public function expectedByMonth(LocalDate $from, LocalDate $to, string $currency): array;

    /**
     * What was paid toward those charges per month of the payment's received date, reversals left out.
     *
     * @return array<string, int>
     */
    public function collectedByMonth(LocalDate $from, LocalDate $to, string $currency): array;

    /**
     * The overdue charges owing the most, oldest first among equals.
     *
     * @return list<array{id: string, type: string, description: ?string, due_date: string, grace_days: int,
     *     remaining: int, renter_id: string, renter_name: string, unit_id: ?string, unit_name: ?string}>
     */
    public function overdue(LocalDate $today, string $currency, int $limit): array;

    /**
     * Current contracts that end by `$soon` and were not renewed, soonest first.
     *
     * @return list<array{id: string, end_date: string, renter_id: string, renter_name: string, unit_id: string,
     *     unit_name: string}>
     */
    public function expiring(LocalDate $today, LocalDate $soon, int $limit): array;

    /**
     * Maintenance requests still being handled, oldest first.
     *
     * @return list<array{id: string, title: string, status: string, created_at: string, unit_id: string,
     *     unit_name: string}>
     */
    public function maintenance(int $limit): array;
}
