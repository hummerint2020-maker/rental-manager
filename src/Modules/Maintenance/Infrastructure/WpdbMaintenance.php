<?php

declare(strict_types=1);

namespace RentalManager\Modules\Maintenance\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Maintenance\Application\MaintenanceStore;
use RentalManager\Modules\Maintenance\Domain\MaintenanceFilter;
use RentalManager\Modules\Maintenance\Domain\MaintenanceRequest;
use RentalManager\Modules\Maintenance\Domain\MaintenanceStatus;
use RentalManager\Modules\Maintenance\Domain\MaintenanceUpdate;
use RuntimeException;

final class WpdbMaintenance extends TenantRepository implements MaintenanceStore
{
    private const COLUMNS = 'id, public_id, unit_id, renter_id, title, description, status, assignee, expense_id, '
        . 'reported_by, reporter_type, resolved_at, closed_at, cancelled_at, created_at, updated_at';
    private const UPDATE_COLUMNS = 'id, public_id, request_id, author_id, author_type, status_from, status_to, note, '
        . 'created_at';

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $requests,
        private readonly string $updates,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function add(
        int $unitId,
        ?int $renterId,
        string $title,
        ?string $description,
        ?int $reportedBy,
        string $reporterType,
        DateTimeImmutable $now
    ): MaintenanceRequest {
        $publicId = $this->ids->generate();
        $stamp = self::time($now);
        $this->insert($this->requests, [
            'public_id' => $publicId,
            'unit_id' => $unitId,
            'renter_id' => $renterId,
            'title' => $title,
            'description' => $description,
            'status' => MaintenanceStatus::Open->value,
            'reported_by' => $reportedBy,
            'reporter_type' => $reporterType,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
        return $this->find($publicId) ?? throw new RuntimeException('The new request could not be read back.');
    }

    public function find(string $publicId, bool $forUpdate = false): ?MaintenanceRequest
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s'
                . ($forUpdate ? ' FOR UPDATE' : ''),
            $this->requests,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::request($row);
    }

    public function save(MaintenanceRequest $request): void
    {
        $columns = [
            'status' => $request->status()->value,
            'assignee' => $request->assignee(),
            'expense_id' => $request->expenseId(),
            'resolved_at' => self::maybe($request->resolvedAt()),
            'closed_at' => self::maybe($request->closedAt()),
            'cancelled_at' => self::maybe($request->cancelledAt()),
            'updated_at' => self::time($request->updatedAt()),
        ];
        // MySQL counts a row whose values did not change as unaffected, so 0 is a successful save too.
        $this->update($this->requests, $columns, $request->id);
    }

    public function search(MaintenanceFilter $filter, int $offset, int $limit): array
    {
        $where = ' WHERE account_id = %d';
        $params = [$this->requests, $this->context->accountId];
        if ($filter->statuses !== []) {
            $where .= ' AND status IN (' . implode(', ', array_fill(0, count($filter->statuses), '%s')) . ')';
            foreach ($filter->statuses as $status) {
                $params[] = $status->value;
            }
        }
        if ($filter->unitId !== null) {
            $where .= ' AND unit_id = %d';
            $params[] = $filter->unitId;
        }
        if ($filter->renterId !== null) {
            $where .= ' AND renter_id = %d';
            $params[] = $filter->renterId;
        }
        $total = (int) ($this->db->fetchRow('SELECT COUNT(*) AS n FROM %i' . $where, ...$params)['n'] ?? 0);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i' . $where . ' ORDER BY id DESC LIMIT %d OFFSET %d',
            ...[...$params, $limit, $offset]
        );
        return [array_map(self::request(...), $rows), $total];
    }

    public function addUpdate(
        int $requestId,
        ?int $authorId,
        string $authorType,
        ?MaintenanceStatus $from,
        ?MaintenanceStatus $to,
        ?string $note,
        DateTimeImmutable $now
    ): MaintenanceUpdate {
        $publicId = $this->ids->generate();
        $this->insert($this->updates, [
            'public_id' => $publicId,
            'request_id' => $requestId,
            'author_id' => $authorId,
            'author_type' => $authorType,
            'status_from' => $from?->value,
            'status_to' => $to?->value,
            'note' => $note,
            'created_at' => self::time($now),
        ]);
        $row = $this->db->fetchRow(
            'SELECT ' . self::UPDATE_COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s',
            $this->updates,
            $this->context->accountId,
            $publicId
        );
        return $row === null
            ? throw new RuntimeException('The new update could not be read back.')
            : self::entry($row);
    }

    public function updates(int $requestId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT ' . self::UPDATE_COLUMNS . ' FROM %i WHERE account_id = %d AND request_id = %d ORDER BY id ASC',
            $this->updates,
            $this->context->accountId,
            $requestId
        );
        return array_map(self::entry(...), $rows);
    }

    /** @param array<string, mixed> $row */
    private static function request(array $row): MaintenanceRequest
    {
        return new MaintenanceRequest(
            (int) $row['id'],
            (string) $row['public_id'],
            (int) $row['unit_id'],
            self::int($row['renter_id']),
            (string) $row['title'],
            $row['description'] === null ? null : (string) $row['description'],
            MaintenanceStatus::from((string) $row['status']),
            $row['assignee'] === null ? null : (string) $row['assignee'],
            self::int($row['expense_id']),
            self::int($row['reported_by']),
            (string) $row['reporter_type'],
            self::date($row['created_at']) ?? new DateTimeImmutable('@0'),
            self::date($row['updated_at']) ?? new DateTimeImmutable('@0'),
            self::date($row['resolved_at']),
            self::date($row['closed_at']),
            self::date($row['cancelled_at'])
        );
    }

    /** @param array<string, mixed> $row */
    private static function entry(array $row): MaintenanceUpdate
    {
        return new MaintenanceUpdate(
            (int) $row['id'],
            (string) $row['public_id'],
            (int) $row['request_id'],
            self::int($row['author_id']),
            (string) $row['author_type'],
            $row['status_from'] === null ? null : MaintenanceStatus::from((string) $row['status_from']),
            $row['status_to'] === null ? null : MaintenanceStatus::from((string) $row['status_to']),
            $row['note'] === null ? null : (string) $row['note'],
            self::date($row['created_at']) ?? new DateTimeImmutable('@0')
        );
    }

    private static function int(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        return $value === null ? null : new DateTimeImmutable((string) $value, new DateTimeZone('UTC'));
    }

    private static function maybe(?DateTimeImmutable $value): ?string
    {
        return $value === null ? null : self::time($value);
    }

    private static function time(DateTimeImmutable $value): string
    {
        return $value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
