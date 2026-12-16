<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\DbException;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Application\DepositStore;
use RentalManager\Modules\Billing\Domain\ChargeType;
use RentalManager\Modules\Billing\Domain\Deposit\DepositSettlement;
use RentalManager\Modules\Billing\Domain\Deposit\SettlementLine;
use RentalManager\Modules\Billing\Domain\Deposit\SettlementLineType;
use RentalManager\Modules\Billing\Domain\Deposit\SettlementStatus;
use RentalManager\Modules\Billing\Domain\PaymentMethod;
use RentalManager\Modules\Billing\Domain\TransactionKind;
use RentalManager\Modules\Billing\Domain\TransactionStatus;

final class WpdbDeposits extends TenantRepository implements DepositStore
{
    private const DUPLICATE_KEY = 1062;
    private const COLUMNS = 'id, public_id, contract_id, renter_id, status, currency, settled_on, refund_method, '
        . 'refund_reference, note, held_amount, refund_amount, shortfall_amount, refund_transaction_id, '
        . 'finalized_by, finalized_at, reversed_by, reversed_at, reverse_reason, created_at, updated_at';

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table,
        private readonly string $lines,
        private readonly string $charges,
        private readonly string $allocations,
        private readonly string $transactions,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function open(
        int $contractId,
        int $renterId,
        string $currency,
        ?int $createdBy,
        DateTimeImmutable $now
    ): DepositSettlement {
        $stamp = self::time($now);
        $publicId = $this->ids->generate();
        try {
            $this->insert($this->table, [
                'public_id' => $publicId,
                'contract_id' => $contractId,
                'open_contract_id' => $contractId,
                'renter_id' => $renterId,
                'status' => SettlementStatus::Draft->value,
                'currency' => $currency,
                'created_by' => $createdBy,
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);
        } catch (DbException $error) {
            if ($error->getCode() === self::DUPLICATE_KEY) {
                throw new Conflict(
                    'settlement_exists',
                    'This contract already has a deposit settlement.',
                    [],
                    $error
                );
            }
            throw $error;
        }
        return $this->find($publicId) ?? throw new LogicException('The settlement just stored was not found.');
    }

    public function find(string $publicId, bool $forUpdate = false): ?DepositSettlement
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s'
                . ($forUpdate ? ' FOR UPDATE' : ''),
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : $this->settlement($row, $forUpdate);
    }

    public function current(int $contractId): ?DepositSettlement
    {
        return $this->currentOf([$contractId])[$contractId] ?? null;
    }

    public function currentOf(array $contractIds): array
    {
        $contractIds = array_values(array_unique($contractIds));
        if ($contractIds === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND open_contract_id IN ('
                . implode(', ', array_fill(0, count($contractIds), '%d')) . ')',
            $this->table,
            $this->context->accountId,
            ...$contractIds
        );
        $found = [];
        foreach ($rows as $row) {
            $settlement = $this->settlement($row, false);
            $found[$settlement->contractId] = $settlement;
        }
        return $found;
    }

    public function save(DepositSettlement $settlement): void
    {
        $time = static fn (?DateTimeImmutable $at): ?string => $at === null ? null : self::time($at);
        $stamp = self::time($settlement->updatedAt() ?? throw new LogicException('A stored settlement has a time.'));
        $live = $settlement->status() !== SettlementStatus::Reversed;
        $this->update($this->table, [
            'open_contract_id' => $live ? $settlement->contractId : null,
            'status' => $settlement->status()->value,
            'settled_on' => $settlement->settledOn()?->value,
            'refund_method' => $settlement->refundMethod()?->value,
            'refund_reference' => $settlement->refundReference(),
            'note' => $settlement->note(),
            'held_amount' => $settlement->held()?->amount,
            'refund_amount' => $settlement->refund()?->amount,
            'shortfall_amount' => $settlement->shortfall()?->amount,
            'refund_transaction_id' => $settlement->refundTransactionId(),
            'finalized_by' => $settlement->finalizedBy(),
            'finalized_at' => $time($settlement->finalizedAt()),
            'reversed_by' => $settlement->reversedBy(),
            'reversed_at' => $time($settlement->reversedAt()),
            'reverse_reason' => $settlement->reverseReason(),
            'updated_at' => $stamp,
        ], $settlement->id);
        $this->db->execute(
            'DELETE FROM %i WHERE account_id = %d AND settlement_id = %d',
            $this->lines,
            $this->context->accountId,
            $settlement->id
        );
        foreach ($settlement->lines() as $position => $line) {
            $this->insert($this->lines, [
                'settlement_id' => $settlement->id,
                'position' => $position,
                'type' => $line->type->value,
                'description' => $line->description,
                'amount' => $line->amount?->amount,
                'charge_id' => $line->chargeId,
                'transaction_id' => $line->transactionId,
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);
        }
    }

    public function heldByContract(?array $contractIds): array
    {
        if ($contractIds !== null) {
            $contractIds = array_values(array_unique($contractIds));
            if ($contractIds === []) {
                return [];
            }
        }
        $in = $contractIds === null ? '' : ' IN (' . implode(', ', array_fill(0, count($contractIds), '%d')) . ')';
        $paid = $this->db->fetchAll(
            'SELECT c.contract_id, c.renter_id, SUM(a.amount) AS amount FROM %i c'
                . ' JOIN %i a ON a.account_id = c.account_id AND a.charge_id = c.id AND a.reversed_at IS NULL'
                . ' WHERE c.account_id = %d AND c.type = %s AND c.contract_id IS NOT NULL'
                . ($in === '' ? '' : ' AND c.contract_id' . $in)
                . ' GROUP BY c.contract_id, c.renter_id',
            $this->charges,
            $this->allocations,
            $this->context->accountId,
            ChargeType::Deposit->value,
            ...($contractIds ?? [])
        );
        $drawn = $this->db->fetchAll(
            'SELECT t.contract_id, t.renter_id, SUM(t.amount) AS amount FROM %i t'
                . ' WHERE t.account_id = %d AND t.status = %s AND t.contract_id IS NOT NULL'
                . ' AND t.kind IN (%s, %s)'
                . ($in === '' ? '' : ' AND t.contract_id' . $in)
                . ' GROUP BY t.contract_id, t.renter_id',
            $this->transactions,
            $this->context->accountId,
            TransactionStatus::Posted->value,
            TransactionKind::DepositApplication->value,
            TransactionKind::Refund->value,
            ...($contractIds ?? [])
        );
        $held = [];
        foreach ($paid as $row) {
            $held[(int) $row['contract_id']] = [
                'renter_id' => (int) $row['renter_id'],
                'amount' => (int) $row['amount'],
            ];
        }
        foreach ($drawn as $row) {
            $id = (int) $row['contract_id'];
            $held[$id] = [
                'renter_id' => (int) $row['renter_id'],
                'amount' => ($held[$id]['amount'] ?? 0) - (int) $row['amount'],
            ];
        }
        ksort($held);
        return $held;
    }

    /** @param array<string, mixed> $row */
    private function settlement(array $row, bool $forUpdate): DepositSettlement
    {
        $currency = (string) $row['currency'];
        $money = static fn (mixed $amount): ?Money => $amount === null ? null : new Money((int) $amount, $currency);
        $int = static fn (mixed $value): ?int => $value === null ? null : (int) $value;
        $utc = new DateTimeZone('UTC');
        $time = static fn (mixed $value): ?DateTimeImmutable => $value === null
            ? null
            : new DateTimeImmutable((string) $value, $utc);
        $lines = [];
        foreach (
            $this->db->fetchAll(
                'SELECT type, description, amount, charge_id, transaction_id FROM %i'
                    . ' WHERE account_id = %d AND settlement_id = %d ORDER BY position, id'
                    . ($forUpdate ? ' FOR UPDATE' : ''),
                $this->lines,
                $this->context->accountId,
                (int) $row['id']
            ) as $line
        ) {
            $lines[] = new SettlementLine(
                SettlementLineType::from((string) $line['type']),
                $line['description'] === null ? null : (string) $line['description'],
                $money($line['amount']),
                $int($line['charge_id']),
                $int($line['transaction_id'])
            );
        }
        return new DepositSettlement(
            (int) $row['id'],
            (string) $row['public_id'],
            (int) $row['contract_id'],
            (int) $row['renter_id'],
            SettlementStatus::from((string) $row['status']),
            $currency,
            $row['settled_on'] === null ? null : new LocalDate((string) $row['settled_on']),
            $row['refund_method'] === null ? null : PaymentMethod::from((string) $row['refund_method']),
            $row['refund_reference'] === null ? null : (string) $row['refund_reference'],
            $row['note'] === null ? null : (string) $row['note'],
            $lines,
            $money($row['held_amount']),
            $money($row['refund_amount']),
            $money($row['shortfall_amount']),
            $int($row['refund_transaction_id']),
            $int($row['finalized_by']),
            $time($row['finalized_at']),
            $int($row['reversed_by']),
            $time($row['reversed_at']),
            $row['reverse_reason'] === null ? null : (string) $row['reverse_reason'],
            $time($row['created_at']),
            $time($row['updated_at'])
        );
    }

    private static function time(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
