<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\ReceiptFilter;
use RentalManager\Modules\Billing\Application\ReceiptStore;
use RentalManager\Modules\Billing\Domain\Receipt;
use RentalManager\Modules\Billing\Domain\ReceiptStatus;

final class WpdbReceipts extends TenantRepository implements ReceiptStore
{
    private const COLUMNS = 'id, public_id, transaction_id, renter_id, receipt_number, status, received_on, amount, '
        . 'currency, snapshot, issued_at, voided_at, voided_by, void_reason, replaces_receipt_id';

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function add(
        int $transactionId,
        int $renterId,
        string $number,
        LocalDate $receivedOn,
        Money $amount,
        array $snapshot,
        DateTimeImmutable $issuedAt,
        ?int $replacesReceiptId
    ): Receipt {
        $stamp = self::time($issuedAt);
        $publicId = $this->ids->generate();
        $this->insert($this->table, [
            'public_id' => $publicId,
            'transaction_id' => $transactionId,
            'renter_id' => $renterId,
            'receipt_number' => $number,
            'status' => ReceiptStatus::Issued->value,
            'received_on' => $receivedOn->value,
            'amount' => $amount->amount,
            'currency' => $amount->currency,
            'snapshot' => self::json($snapshot),
            'issued_at' => $stamp,
            'replaces_receipt_id' => $replacesReceiptId,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
        return $this->find($publicId) ?? throw new LogicException('The receipt just stored was not found.');
    }

    public function find(string $publicId, bool $forUpdate = false): ?Receipt
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s'
                . ($forUpdate ? ' FOR UPDATE' : ''),
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::receipt($row);
    }

    public function replacing(int $receiptId): ?Receipt
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND replaces_receipt_id = %d'
                . ' ORDER BY id LIMIT 1',
            $this->table,
            $this->context->accountId,
            $receiptId
        );
        return $row === null ? null : self::receipt($row);
    }

    public function byTransaction(int $transactionId, bool $forUpdate = false): ?Receipt
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND transaction_id = %d'
                . ($forUpdate ? ' FOR UPDATE' : ''),
            $this->table,
            $this->context->accountId,
            $transactionId
        );
        return $row === null ? null : self::receipt($row);
    }

    public function byTransactions(array $transactionIds): array
    {
        $ids = array_values(array_unique($transactionIds));
        if ($ids === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND transaction_id IN ('
                . implode(', ', array_fill(0, count($ids), '%d')) . ')',
            $this->table,
            $this->context->accountId,
            ...$ids
        );
        $receipts = [];
        foreach ($rows as $row) {
            $receipt = self::receipt($row);
            $receipts[$receipt->transactionId] = $receipt;
        }
        return $receipts;
    }

    public function search(ReceiptFilter $filter, int $offset, int $limit): array
    {
        $where = 'account_id = %d';
        $params = [$this->context->accountId];
        if ($filter->renterId !== null) {
            $where .= ' AND renter_id = %d';
            $params[] = $filter->renterId;
        }
        if ($filter->status !== null) {
            $where .= ' AND status = %s';
            $params[] = $filter->status->value;
        }
        if ($filter->from !== null) {
            $where .= ' AND received_on >= %s';
            $params[] = $filter->from->value;
        }
        if ($filter->to !== null) {
            $where .= ' AND received_on <= %s';
            $params[] = $filter->to->value;
        }
        if ($filter->number !== null) {
            $where .= ' AND receipt_number LIKE %s';
            $params[] = '%' . addcslashes($filter->number, '\\%_') . '%';
        }
        $total = (int) $this->db->fetchValue('SELECT COUNT(*) FROM %i WHERE ' . $where, $this->table, ...$params);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE ' . $where
                . ' ORDER BY received_on DESC, id DESC LIMIT %d OFFSET %d',
            $this->table,
            ...[...$params, $limit, $offset]
        );
        return [array_map(self::receipt(...), $rows), $total];
    }

    public function save(Receipt $receipt, DateTimeImmutable $now): void
    {
        $voided = $receipt->voidedAt();
        $this->update($this->table, [
            'status' => $receipt->status()->value,
            'voided_at' => $voided === null ? null : self::time($voided),
            'voided_by' => $receipt->voidedBy(),
            'void_reason' => $receipt->voidReason(),
            'updated_at' => self::time($now),
        ], $receipt->id);
    }

    /** @param array<string, mixed> $row */
    private static function receipt(array $row): Receipt
    {
        $snapshot = json_decode((string) $row['snapshot'], true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($snapshot)) {
            throw new LogicException('A receipt snapshot is not an object.');
        }
        /** @var array<string, mixed> $snapshot */
        $utc = new DateTimeZone('UTC');
        return new Receipt(
            (int) $row['id'],
            (string) $row['public_id'],
            (int) $row['transaction_id'],
            (int) $row['renter_id'],
            (string) $row['receipt_number'],
            ReceiptStatus::from((string) $row['status']),
            new LocalDate((string) $row['received_on']),
            new Money((int) $row['amount'], (string) $row['currency']),
            $snapshot,
            new DateTimeImmutable((string) $row['issued_at'], $utc),
            $row['voided_at'] === null ? null : new DateTimeImmutable((string) $row['voided_at'], $utc),
            $row['voided_by'] === null ? null : (int) $row['voided_by'],
            $row['void_reason'] === null ? null : (string) $row['void_reason'],
            $row['replaces_receipt_id'] === null ? null : (int) $row['replaces_receipt_id']
        );
    }

    /** @param array<string, mixed> $value */
    private static function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function time(DateTimeImmutable $now): string
    {
        return $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
