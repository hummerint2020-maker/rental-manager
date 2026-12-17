<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Leasing\Application\ContractStore;
use RentalManager\Modules\Leasing\Domain\Contract;
use RentalManager\Modules\Leasing\Domain\ContractStatus;
use RentalManager\Modules\Leasing\Domain\ContractTerms;
use RentalManager\Modules\Leasing\Domain\LateFeeType;
use RuntimeException;

final class WpdbContracts extends TenantRepository implements ContractStore
{
    public const COLUMNS = 'id, public_id, unit_id, renter_id, status, start_date, end_date, tracking_start_date, '
        . 'termination_date, rent_amount, currency, frequency, due_day, grace_days, late_fee_type, late_fee_value, '
        . 'increase_type, increase_value, deposit_amount, deposit_carried_over, renews_contract_id, terms, '
        . 'activated_at, closed_at';
    /** Statuses that hold a unit for their dates. */
    public const HOLDING = ['active', 'terminated'];

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function add(
        ContractTerms $terms,
        ?int $renewsContractId,
        ?int $createdBy,
        DateTimeImmutable $now
    ): Contract {
        $publicId = $this->ids->generate();
        $stamp = self::time($now);
        $this->insert($this->table, ['public_id' => $publicId, 'status' => ContractStatus::Draft->value]
            + self::columns($terms) + [
                'renews_contract_id' => $renewsContractId,
                'created_by' => $createdBy,
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);
        return $this->find($publicId) ?? throw new RuntimeException('The new contract could not be read back.');
    }

    public function find(string $publicId, bool $forUpdate = false): ?Contract
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s'
                . ($forUpdate ? ' FOR UPDATE' : ''),
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::contract($row);
    }

    public function findById(int $id): ?Contract
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND id = %d',
            $this->table,
            $this->context->accountId,
            $id
        );
        return $row === null ? null : self::contract($row);
    }

    public function findByIds(array $ids): array
    {
        $contracts = [];
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
            $rows = $this->db->fetchAll(
                'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND id IN ('
                    . implode(', ', array_fill(0, count($chunk), '%d')) . ')',
                $this->table,
                $this->context->accountId,
                ...$chunk
            );
            foreach ($rows as $row) {
                $contract = self::contract($row);
                $contracts[$contract->id] = $contract;
            }
        }
        return $contracts;
    }

    public function save(Contract $contract, DateTimeImmutable $now): void
    {
        $this->update($this->table, ['status' => $contract->status()->value] + self::columns($contract->terms()) + [
            'termination_date' => $contract->terminationDate()?->value,
            'activated_at' => $contract->activatedAt() === null ? null : self::time($contract->activatedAt()),
            'closed_at' => $contract->closedAt() === null ? null : self::time($contract->closedAt()),
            'updated_at' => self::time($now),
        ], $contract->id);
    }

    public function overlaps(int $unitId, LocalDate $start, LocalDate $end, int $exceptId): bool
    {
        return $this->db->fetchValue(
            'SELECT id FROM %i WHERE account_id = %d AND unit_id = %d AND status IN (%s, %s) AND id <> %d'
                . ' AND start_date <= %s AND COALESCE(termination_date, end_date) >= %s LIMIT 1',
            $this->table,
            $this->context->accountId,
            $unitId,
            self::HOLDING[0],
            self::HOLDING[1],
            $exceptId,
            $end->value,
            $start->value
        ) !== null;
    }

    public function renewalOf(int $contractId): ?Contract
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND renews_contract_id = %d AND status <> %s'
                . ' ORDER BY id LIMIT 1',
            $this->table,
            $this->context->accountId,
            $contractId,
            ContractStatus::Discarded->value
        );
        return $row === null ? null : self::contract($row);
    }

    public function renewed(array $contractIds): array
    {
        $ids = array_values(array_unique($contractIds));
        if ($ids === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT DISTINCT renews_contract_id FROM %i WHERE account_id = %d AND status <> %s'
                . ' AND renews_contract_id IN (' . implode(', ', array_fill(0, count($ids), '%d')) . ')',
            $this->table,
            $this->context->accountId,
            ContractStatus::Discarded->value,
            ...$ids
        );
        return array_map(static fn (array $row): int => (int) $row['renews_contract_id'], $rows);
    }

    public function search(array $statuses, ?int $unitId, ?int $renterId, int $offset, int $limit): array
    {
        $where = 'account_id = %d';
        $params = [$this->context->accountId];
        if ($statuses !== []) {
            $where .= ' AND status IN (' . implode(', ', array_fill(0, count($statuses), '%s')) . ')';
            array_push($params, ...$statuses);
        }
        if ($unitId !== null) {
            $where .= ' AND unit_id = %d';
            $params[] = $unitId;
        }
        if ($renterId !== null) {
            $where .= ' AND renter_id = %d';
            $params[] = $renterId;
        }
        $total = (int) $this->db->fetchValue('SELECT COUNT(*) FROM %i WHERE ' . $where, $this->table, ...$params);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE ' . $where
                . ' ORDER BY start_date DESC, id DESC LIMIT %d OFFSET %d',
            $this->table,
            ...[...$params, $limit, $offset]
        );
        return [array_map(self::contract(...), $rows), $total];
    }

    public function activeEndingOn(array $dates): array
    {
        if ($dates === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT " . self::COLUMNS . " FROM %i WHERE account_id = %d AND status = 'active' AND end_date IN ("
                . implode(', ', array_fill(0, count($dates), '%s')) . ') ORDER BY id',
            $this->table,
            $this->context->accountId,
            ...array_map(static fn (LocalDate $date): string => $date->value, $dates)
        );
        return array_map(self::contract(...), $rows);
    }

    /** @return array<string, int|string|null> */
    private static function columns(ContractTerms $terms): array
    {
        return [
            'unit_id' => $terms->unitId,
            'renter_id' => $terms->renterId,
            'start_date' => $terms->startDate->value,
            'end_date' => $terms->endDate->value,
            'tracking_start_date' => $terms->trackingStartDate?->value,
            'rent_amount' => $terms->rent->amount,
            'currency' => $terms->rent->currency,
            'frequency' => $terms->frequency,
            'due_day' => $terms->dueDay,
            'grace_days' => $terms->graceDays,
            'late_fee_type' => $terms->lateFeeType->value,
            'late_fee_value' => $terms->lateFeeValue,
            'increase_type' => $terms->increaseType,
            'increase_value' => $terms->increaseValue,
            'deposit_amount' => $terms->deposit->amount,
            'deposit_carried_over' => $terms->depositCarriedOver ? 1 : 0,
            'terms' => $terms->text,
        ];
    }

    /** @param array<string, mixed> $row */
    public static function contract(array $row): Contract
    {
        $utc = new DateTimeZone('UTC');
        $date = static fn (mixed $value): ?LocalDate => $value === null ? null : new LocalDate((string) $value);
        $time = static fn (mixed $value): ?DateTimeImmutable => $value === null
            ? null
            : new DateTimeImmutable((string) $value, $utc);
        $currency = (string) $row['currency'];
        return new Contract(
            (int) $row['id'],
            (string) $row['public_id'],
            new ContractTerms(
                (int) $row['unit_id'],
                (int) $row['renter_id'],
                new LocalDate((string) $row['start_date']),
                new LocalDate((string) $row['end_date']),
                $date($row['tracking_start_date']),
                new Money((int) $row['rent_amount'], $currency),
                (int) $row['frequency'],
                $row['due_day'] === null ? null : (int) $row['due_day'],
                (int) $row['grace_days'],
                LateFeeType::from((string) $row['late_fee_type']),
                (int) $row['late_fee_value'],
                (string) $row['increase_type'],
                (int) $row['increase_value'],
                new Money((int) $row['deposit_amount'], $currency),
                (int) $row['deposit_carried_over'] === 1,
                $row['terms'] === null ? null : (string) $row['terms']
            ),
            ContractStatus::from((string) $row['status']),
            $row['renews_contract_id'] === null ? null : (int) $row['renews_contract_id'],
            $date($row['termination_date']),
            $time($row['activated_at']),
            $time($row['closed_at'])
        );
    }

    private static function time(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
