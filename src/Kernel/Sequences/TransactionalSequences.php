<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Sequences;

use InvalidArgumentException;
use OverflowException;
use RentalManager\Kernel\Db\TransactionalUnitOfWork;
use RentalManager\Kernel\Tenancy\AccountContext;
use RuntimeException;

final class TransactionalSequences implements Sequences
{
    public function __construct(
        private readonly TransactionalUnitOfWork $work,
        private readonly AccountContext $context,
        private readonly string $table
    ) {
    }

    public function next(string $name, string|int $period): int
    {
        $period = (string) $period;
        if ($name === '' || strlen($name) > 64 || $period === '' || strlen($period) > 64) {
            throw new InvalidArgumentException('Sequence name and period must contain 1 to 64 bytes.');
        }
        $db = $this->work->connectionForWrite();
        $key = [$this->table, $this->context->accountId, $name, $period];
        // Insert first so concurrent first use contends on the same unique key, even on MySQL 5.7.
        $db->execute(
            'INSERT INTO %i (account_id, name, period, next_value, created_at, updated_at) '
                . 'VALUES (%d, %s, %s, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id = id',
            ...$key
        );
        $where = ' WHERE account_id = %d AND name = %s AND period = %s';
        $stored = $db->fetchValue('SELECT next_value FROM %i' . $where . ' FOR UPDATE', ...$key);
        $number = (int) $stored;
        if ($number < 1 || (string) $number !== $stored) {
            throw new OverflowException('Sequence value is outside the positive PHP integer range.');
        }
        $advance = 'UPDATE %i SET next_value = next_value + 1, updated_at = UTC_TIMESTAMP()' . $where;
        if ($db->execute($advance, ...$key) !== 1) {
            throw new RuntimeException('Could not advance the locked sequence.');
        }
        return $number;
    }
}
