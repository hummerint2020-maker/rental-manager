<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Application\TransactionStore;
use RentalManager\Modules\Billing\Domain\Ledger\Allocation;
use RentalManager\Modules\Billing\Domain\Ledger\Transaction;
use RentalManager\Modules\Billing\Domain\TransactionDirection;
use RentalManager\Modules\Billing\Domain\TransactionDraft;
use RentalManager\Modules\Billing\Domain\TransactionKind;
use RentalManager\Modules\Billing\Domain\TransactionStatus;

final class WpdbTransactions extends TenantRepository implements TransactionStore
{
    private const COLUMNS = 'id, public_id, kind, direction, status, renter_id, contract_id, amount, currency, '
        . 'received_on, method, reference, reverses_transaction_id, created_at';

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $transactions,
        private readonly string $allocations,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function post(TransactionDraft $draft, ?int $createdBy, DateTimeImmutable $now): int
    {
        $stamp = self::time($now);
        $publicId = $this->ids->generate();
        $this->insert($this->transactions, [
            'public_id' => $publicId,
            'renter_id' => $draft->renterId,
            'contract_id' => $draft->contractId,
            'direction' => $draft->direction->value,
            'kind' => $draft->kind->value,
            'status' => TransactionStatus::Posted->value,
            'amount' => $draft->amount->amount,
            'currency' => $draft->amount->currency,
            'received_on' => $draft->receivedOn->value,
            'method' => $draft->method?->value,
            'reference' => $draft->reference,
            'reverses_transaction_id' => $draft->reversesTransactionId,
            'source_submission_id' => $draft->sourceSubmissionId,
            'created_by' => $createdBy,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
        return (int) $this->db->fetchValue(
            'SELECT id FROM %i WHERE account_id = %d AND public_id = %s',
            $this->transactions,
            $this->context->accountId,
            $publicId
        );
    }

    public function allocate(
        int $transactionId,
        int $chargeId,
        Money $amount,
        ?int $createdBy,
        DateTimeImmutable $now
    ): void {
        $stamp = self::time($now);
        $this->insert($this->allocations, [
            'transaction_id' => $transactionId,
            'charge_id' => $chargeId,
            'amount' => $amount->amount,
            'currency' => $amount->currency,
            'created_by' => $createdBy,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
    }

    public function find(string $publicId): ?Transaction
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s',
            $this->transactions,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::transaction($row);
    }

    public function byId(int $id): ?Transaction
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND id = %d',
            $this->transactions,
            $this->context->accountId,
            $id
        );
        return $row === null ? null : self::transaction($row);
    }

    public function lock(array $ids, ?int $ofRenter = null): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        if ($ids === [] && $ofRenter === null) {
            return [];
        }
        $match = [];
        $params = [$this->transactions, $this->context->accountId];
        if ($ids !== []) {
            $match[] = 'id IN (' . implode(', ', array_fill(0, count($ids), '%d')) . ')';
            array_push($params, ...$ids);
        }
        if ($ofRenter !== null) {
            $match[] = 'renter_id = %d';
            $params[] = $ofRenter;
        }
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND (' . implode(' OR ', $match) . ')'
                . ' ORDER BY id FOR UPDATE',
            ...$params
        );
        return array_map(self::transaction(...), $rows);
    }

    public function liveAllocations(array $transactionIds, array $chargeIds): array
    {
        $match = [];
        $params = [$this->allocations, $this->context->accountId];
        foreach (['transaction_id' => $transactionIds, 'charge_id' => $chargeIds] as $column => $ids) {
            $ids = array_values(array_unique($ids));
            if ($ids !== []) {
                $match[] = $column . ' IN (' . implode(', ', array_fill(0, count($ids), '%d')) . ')';
                array_push($params, ...$ids);
            }
        }
        if ($match === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT id, transaction_id, charge_id, amount, currency FROM %i WHERE account_id = %d'
                . ' AND reversed_at IS NULL AND (' . implode(' OR ', $match) . ') ORDER BY id',
            ...$params
        );
        return array_map(static fn (array $row): Allocation => new Allocation(
            (int) $row['id'],
            (int) $row['transaction_id'],
            (int) $row['charge_id'],
            new Money((int) $row['amount'], (string) $row['currency'])
        ), $rows);
    }

    public function allocationsOf(int $transactionId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT id, transaction_id, charge_id, amount, currency, reversed_at FROM %i'
                . ' WHERE account_id = %d AND transaction_id = %d ORDER BY id',
            $this->allocations,
            $this->context->accountId,
            $transactionId
        );
        return array_map(static function (array $row): Allocation {
            $allocation = new Allocation(
                (int) $row['id'],
                (int) $row['transaction_id'],
                (int) $row['charge_id'],
                new Money((int) $row['amount'], (string) $row['currency'])
            );
            if ($row['reversed_at'] !== null) {
                $allocation->release();
            }
            return $allocation;
        }, $rows);
    }

    public function ofRenter(int $renterId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND renter_id = %d ORDER BY id',
            $this->transactions,
            $this->context->accountId,
            $renterId
        );
        return array_map(self::transaction(...), $rows);
    }

    public function storeAllocations(array $allocations, ?int $createdBy, DateTimeImmutable $now): void
    {
        foreach ($allocations as $allocation) {
            $this->allocate($allocation->transactionId, $allocation->chargeId, $allocation->amount, $createdBy, $now);
        }
    }

    public function release(array $allocations, DateTimeImmutable $now): void
    {
        $stamp = self::time($now);
        foreach ($allocations as $allocation) {
            if ($allocation->id === null) {
                continue;
            }
            $this->update($this->allocations, ['reversed_at' => $stamp, 'updated_at' => $stamp], $allocation->id);
        }
    }

    public function saveStatus(Transaction $transaction, DateTimeImmutable $now): void
    {
        $this->update($this->transactions, [
            'status' => $transaction->status()->value,
            'updated_at' => self::time($now),
        ], $transaction->id);
    }

    /** @param array<string, mixed> $row */
    private static function transaction(array $row): Transaction
    {
        return new Transaction(
            (int) $row['id'],
            (string) $row['public_id'],
            TransactionKind::from((string) $row['kind']),
            TransactionDirection::from((string) $row['direction']),
            TransactionStatus::from((string) $row['status']),
            (int) $row['renter_id'],
            $row['contract_id'] === null ? null : (int) $row['contract_id'],
            new Money((int) $row['amount'], (string) $row['currency']),
            new LocalDate((string) $row['received_on']),
            $row['method'] === null ? null : (string) $row['method'],
            $row['reference'] === null ? null : (string) $row['reference'],
            $row['reverses_transaction_id'] === null ? null : (int) $row['reverses_transaction_id'],
            new DateTimeImmutable((string) $row['created_at'], new DateTimeZone('UTC'))
        );
    }

    private static function time(DateTimeImmutable $now): string
    {
        return $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
