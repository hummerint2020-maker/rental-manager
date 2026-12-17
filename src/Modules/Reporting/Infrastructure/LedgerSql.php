<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Infrastructure;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Time\LocalDate;

/**
 * The two monthly sums every report shares (PLAN T10.1–T10.3), so the dashboard, the income report and the unit
 * statement agree. Expected: what fell due in the month, less waived amounts, cancelled charges and deposits left
 * out. Collected: money applied to those charges (allocations not reversed), dated by the payment's received date;
 * deposits are a liability (DOMAIN §12) and never count. `$unitId` narrows both to one unit's charges.
 */
final class LedgerSql
{
    /** @return array<string, int> by YYYY-MM */
    public static function expectedByMonth(
        Connection $db,
        TablePrefix $prefix,
        int $accountId,
        LocalDate $from,
        LocalDate $to,
        string $currency,
        ?int $unitId = null
    ): array {
        $rows = $db->fetchAll(
            'SELECT SUBSTRING(c.due_date, 1, 7) AS month, SUM(c.amount - COALESCE(c.waived_amount, 0)) AS amount'
                . ' FROM %i c WHERE c.account_id = %d AND c.status <> %s AND c.type <> %s AND c.currency = %s'
                . ' AND c.due_date >= %s AND c.due_date <= %s'
                . ($unitId === null ? '' : ' AND c.unit_id = %d')
                . ' GROUP BY SUBSTRING(c.due_date, 1, 7)',
            $prefix->table('charges'),
            $accountId,
            'cancelled',
            'deposit',
            $currency,
            $from->value,
            $to->value,
            ...($unitId === null ? [] : [$unitId])
        );
        return self::byMonth($rows);
    }

    /** @return array<string, int> by YYYY-MM */
    public static function collectedByMonth(
        Connection $db,
        TablePrefix $prefix,
        int $accountId,
        LocalDate $from,
        LocalDate $to,
        string $currency,
        ?int $unitId = null
    ): array {
        $rows = $db->fetchAll(
            'SELECT SUBSTRING(t.received_on, 1, 7) AS month, SUM(a.amount) AS amount FROM %i a'
                . ' JOIN %i t ON t.account_id = a.account_id AND t.id = a.transaction_id'
                . ' JOIN %i c ON c.account_id = a.account_id AND c.id = a.charge_id'
                . ' WHERE a.account_id = %d AND a.reversed_at IS NULL AND c.type <> %s AND a.currency = %s'
                . ' AND t.received_on >= %s AND t.received_on <= %s'
                . ($unitId === null ? '' : ' AND c.unit_id = %d')
                . ' GROUP BY SUBSTRING(t.received_on, 1, 7)',
            $prefix->table('allocations'),
            $prefix->table('transactions'),
            $prefix->table('charges'),
            $accountId,
            'deposit',
            $currency,
            $from->value,
            $to->value,
            ...($unitId === null ? [] : [$unitId])
        );
        return self::byMonth($rows);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, int>
     */
    private static function byMonth(array $rows): array
    {
        $months = [];
        foreach ($rows as $row) {
            $months[(string) $row['month']] = (int) $row['amount'];
        }
        return $months;
    }
}
