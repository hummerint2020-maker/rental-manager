<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\DbException;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Application\ChargeStore;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\ChargeDraft;
use RentalManager\Modules\Billing\Domain\ChargeStatus;
use RentalManager\Modules\Billing\Domain\ChargeType;
use RuntimeException;

final class WpdbCharges extends TenantRepository implements ChargeStore
{
    private const COLUMNS = 'id, public_id, type, status, renter_id, contract_id, unit_id, period_start, period_end, '
        . 'due_date, amount, currency, paid_amount_cache, grace_days, description, waived_amount, waive_reason, '
        . 'closed_at';
    private const DUPLICATE_KEY = 1062;

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function add(ChargeDraft $draft, ?int $createdBy, DateTimeImmutable $now): Charge
    {
        $publicId = $this->ids->generate();
        $stamp = self::time($now);
        try {
            $this->insert($this->table, [
                'public_id' => $publicId,
                'contract_id' => $draft->contractId,
                'renter_id' => $draft->renterId,
                'unit_id' => $draft->unitId,
                'type' => $draft->type->value,
                'status' => ChargeStatus::Open->value,
                'period_start' => $draft->periodStart?->value,
                'period_end' => $draft->periodEnd?->value,
                'period_key' => $draft->periodStart?->value,
                'due_date' => $draft->dueDate->value,
                'grace_days' => $draft->graceDays,
                'amount' => $draft->amount->amount,
                'currency' => $draft->amount->currency,
                'paid_amount_cache' => 0,
                'description' => $draft->description,
                'created_by' => $createdBy,
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);
        } catch (DbException $error) {
            if ($error->getCode() === self::DUPLICATE_KEY) {
                throw new Conflict('charge_already_exists', 'This period already has a charge.', [
                    'type' => $draft->type->value,
                    'period_start' => $draft->periodStart?->value,
                ], $error);
            }
            throw $error;
        }
        return $this->find($publicId) ?? throw new RuntimeException('The new charge could not be read back.');
    }

    public function find(string $publicId, bool $forUpdate = false): ?Charge
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s'
                . ($forUpdate ? ' FOR UPDATE' : ''),
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::charge($row);
    }

    public function ofContract(int $contractId, bool $forUpdate = false): array
    {
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND contract_id = %d ORDER BY id'
                . ($forUpdate ? ' FOR UPDATE' : ''),
            $this->table,
            $this->context->accountId,
            $contractId
        );
        return array_map(self::charge(...), $rows);
    }

    public function byIds(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND id IN ('
                . implode(', ', array_fill(0, count($ids), '%d')) . ') ORDER BY id',
            $this->table,
            $this->context->accountId,
            ...$ids
        );
        return array_map(self::charge(...), $rows);
    }

    public function search(?int $renterId, ?int $contractId, array $statuses, int $offset, int $limit): array
    {
        $where = 'account_id = %d';
        $params = [$this->context->accountId];
        if ($renterId !== null) {
            $where .= ' AND renter_id = %d';
            $params[] = $renterId;
        }
        if ($contractId !== null) {
            $where .= ' AND contract_id = %d';
            $params[] = $contractId;
        }
        if ($statuses !== []) {
            $where .= ' AND status IN (' . implode(', ', array_fill(0, count($statuses), '%s')) . ')';
            array_push($params, ...$statuses);
        }
        $total = (int) $this->db->fetchValue('SELECT COUNT(*) FROM %i WHERE ' . $where, $this->table, ...$params);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE ' . $where . ' ORDER BY due_date, id LIMIT %d OFFSET %d',
            $this->table,
            ...[...$params, $limit, $offset]
        );
        return [array_map(self::charge(...), $rows), $total];
    }

    public function lock(array $ids, ?int $openOfRenter = null): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        if ($ids === [] && $openOfRenter === null) {
            return [];
        }
        $match = [];
        $params = [$this->table, $this->context->accountId];
        if ($ids !== []) {
            $match[] = 'id IN (' . implode(', ', array_fill(0, count($ids), '%d')) . ')';
            array_push($params, ...$ids);
        }
        if ($openOfRenter !== null) {
            $match[] = '(renter_id = %d AND status = %s)';
            array_push($params, $openOfRenter, ChargeStatus::Open->value);
        }
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND (' . implode(' OR ', $match) . ')'
                . ' ORDER BY id FOR UPDATE',
            ...$params
        );
        return array_map(self::charge(...), $rows);
    }

    public function save(Charge $charge, ?int $actor, DateTimeImmutable $now): void
    {
        $closed = in_array($charge->status(), [ChargeStatus::Waived, ChargeStatus::Cancelled], true);
        $this->update($this->table, [
            'status' => $charge->status()->value,
            'period_end' => $charge->periodEnd()?->value,
            'period_key' => $charge->status() === ChargeStatus::Cancelled ? null : $charge->periodStart?->value,
            'amount' => $charge->amount()->amount,
            'paid_amount_cache' => $charge->paid()->amount,
            'waived_amount' => $charge->waived()?->amount,
            'waive_reason' => $charge->waiveReason(),
            'closed_at' => $charge->closedAt() === null ? null : self::time($charge->closedAt()),
            'closed_by' => $closed ? $actor : null,
            'updated_at' => self::time($now),
        ], $charge->id);
    }

    /** @param array<string, mixed> $row */
    private static function charge(array $row): Charge
    {
        $currency = (string) $row['currency'];
        $date = static fn (mixed $value): ?LocalDate => $value === null ? null : new LocalDate((string) $value);
        return new Charge(
            (int) $row['id'],
            (string) $row['public_id'],
            ChargeType::from((string) $row['type']),
            ChargeStatus::from((string) $row['status']),
            (int) $row['renter_id'],
            $row['contract_id'] === null ? null : (int) $row['contract_id'],
            $row['unit_id'] === null ? null : (int) $row['unit_id'],
            $date($row['period_start']),
            $date($row['period_end']),
            new LocalDate((string) $row['due_date']),
            new Money((int) $row['amount'], $currency),
            new Money((int) $row['paid_amount_cache'], $currency),
            (int) $row['grace_days'],
            $row['description'] === null ? null : (string) $row['description'],
            $row['waived_amount'] === null ? null : new Money((int) $row['waived_amount'], $currency),
            $row['waive_reason'] === null ? null : (string) $row['waive_reason'],
            $row['closed_at'] === null
                ? null
                : new DateTimeImmutable((string) $row['closed_at'], new DateTimeZone('UTC'))
        );
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
