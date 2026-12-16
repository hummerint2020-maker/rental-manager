<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Application\StatementStore;
use RentalManager\Modules\Billing\Domain\StatementAllocation;
use RentalManager\Modules\Billing\Domain\StatementCharge;

final class WpdbStatements extends TenantRepository implements StatementStore
{
    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $charges,
        private readonly string $transactions,
        private readonly string $allocations
    ) {
        parent::__construct($db, $context);
    }

    public function charges(int $renterId, string $currency): array
    {
        $rows = $this->db->fetchAll(
            'SELECT id, public_id, type, period_start, period_end, due_date, amount, description, waived_amount,'
                . ' closed_at, waive_reason, status FROM %i WHERE account_id = %d AND renter_id = %d'
                . " AND currency = %s AND status <> 'cancelled' ORDER BY due_date, id",
            $this->charges,
            $this->context->accountId,
            $renterId,
            $currency
        );
        return array_map(static function (array $row): StatementCharge {
            $waived = $row['status'] === 'waived' && $row['waived_amount'] !== null ? (int) $row['waived_amount'] : 0;
            return new StatementCharge(
                (int) $row['id'],
                (string) $row['public_id'],
                (string) $row['type'],
                $row['period_start'] === null ? null : (string) $row['period_start'],
                $row['period_end'] === null ? null : (string) $row['period_end'],
                new LocalDate((string) $row['due_date']),
                (int) $row['amount'],
                $row['description'] === null ? null : (string) $row['description'],
                $waived,
                $waived > 0 && $row['closed_at'] !== null ? self::utc((string) $row['closed_at']) : null,
                $row['waive_reason'] === null ? null : (string) $row['waive_reason']
            );
        }, $rows);
    }

    public function allocations(int $renterId, string $currency): array
    {
        $rows = $this->db->fetchAll(
            'SELECT a.id, a.transaction_id, a.charge_id, a.amount, a.created_at, a.reversed_at, t.public_id,'
                . ' t.kind, t.received_on, t.method, t.reference, t.created_at AS transaction_created_at'
                . ' FROM %i a JOIN %i t ON t.account_id = a.account_id AND t.id = a.transaction_id'
                . ' WHERE a.account_id = %d AND t.renter_id = %d AND a.currency = %s ORDER BY a.id',
            $this->allocations,
            $this->transactions,
            $this->context->accountId,
            $renterId,
            $currency
        );
        return array_map(static fn (array $row): StatementAllocation => new StatementAllocation(
            (int) $row['id'],
            (int) $row['transaction_id'],
            (string) $row['public_id'],
            (string) $row['kind'],
            new LocalDate((string) $row['received_on']),
            self::utc((string) $row['transaction_created_at']),
            $row['method'] === null ? null : (string) $row['method'],
            $row['reference'] === null ? null : (string) $row['reference'],
            (int) $row['charge_id'],
            (int) $row['amount'],
            self::utc((string) $row['created_at']),
            $row['reversed_at'] === null ? null : self::utc((string) $row['reversed_at'])
        ), $rows);
    }

    private static function utc(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
