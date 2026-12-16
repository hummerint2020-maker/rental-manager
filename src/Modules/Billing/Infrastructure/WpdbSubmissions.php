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
use RentalManager\Modules\Billing\Application\SubmissionStore;
use RentalManager\Modules\Billing\Domain\PaymentMethod;
use RentalManager\Modules\Billing\Domain\Submission;
use RentalManager\Modules\Billing\Domain\SubmissionEvent;
use RentalManager\Modules\Billing\Domain\SubmissionStatus;
use RentalManager\Modules\Billing\Domain\TransactionDirection;
use RentalManager\Modules\Billing\Domain\TransactionKind;

final class WpdbSubmissions extends TenantRepository implements SubmissionStore
{
    private const COLUMNS = 'id, public_id, renter_id, status, claimed_amount, currency, paid_on, method, reference, '
        . 'note, transaction_id, decided_by, decided_at, created_by, created_at, updated_at';

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table,
        private readonly string $items,
        private readonly string $events,
        private readonly string $transactions,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function add(
        int $renterId,
        Money $amount,
        LocalDate $paidOn,
        PaymentMethod $method,
        ?string $reference,
        ?string $note,
        ?int $createdBy,
        DateTimeImmutable $now
    ): Submission {
        $stamp = self::time($now);
        $publicId = $this->ids->generate();
        $this->insert($this->table, [
            'public_id' => $publicId,
            'renter_id' => $renterId,
            'status' => SubmissionStatus::Pending->value,
            'claimed_amount' => $amount->amount,
            'currency' => $amount->currency,
            'paid_on' => $paidOn->value,
            'method' => $method->value,
            'reference' => $reference,
            'note' => $note,
            'created_by' => $createdBy,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
        return $this->find($publicId) ?? throw new LogicException('The submission just stored was not found.');
    }

    public function find(string $publicId, bool $forUpdate = false): ?Submission
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s'
                . ($forUpdate ? ' FOR UPDATE' : ''),
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::submission($row);
    }

    public function save(Submission $submission): void
    {
        $this->update($this->table, [
            'status' => $submission->status()->value,
            'claimed_amount' => $submission->amount()->amount,
            'currency' => $submission->amount()->currency,
            'paid_on' => $submission->paidOn()->value,
            'method' => $submission->method()->value,
            'reference' => $submission->reference(),
            'note' => $submission->note(),
            'updated_at' => self::time($submission->updatedAt()),
        ], $submission->id);
    }

    public function decide(int $submissionId, SubmissionStatus $to, ?int $decidedBy, DateTimeImmutable $now): bool
    {
        $stamp = self::time($now);
        return $this->db->execute(
            'UPDATE %i SET status = %s, decided_by = ' . ($decidedBy === null ? 'NULL' : '%d')
                . ', decided_at = %s, updated_at = %s WHERE account_id = %d AND id = %d AND status = %s',
            $this->table,
            ...[
                $to->value,
                ...($decidedBy === null ? [] : [$decidedBy]),
                $stamp,
                $stamp,
                $this->context->accountId,
                $submissionId,
                SubmissionStatus::Pending->value,
            ]
        ) === 1;
    }

    public function linkTransaction(int $submissionId, int $transactionId): void
    {
        $this->update($this->table, ['transaction_id' => $transactionId], $submissionId);
    }

    public function setItems(int $submissionId, array $chargeIds, DateTimeImmutable $now): void
    {
        $this->db->execute(
            'DELETE FROM %i WHERE account_id = %d AND submission_id = %d',
            $this->items,
            $this->context->accountId,
            $submissionId
        );
        $ids = array_values(array_unique($chargeIds));
        sort($ids);
        foreach ($ids as $chargeId) {
            $this->insert($this->items, [
                'submission_id' => $submissionId,
                'charge_id' => $chargeId,
                'created_at' => self::time($now),
            ]);
        }
    }

    public function items(array $submissionIds): array
    {
        $ids = array_values(array_unique($submissionIds));
        if ($ids === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT submission_id, charge_id FROM %i WHERE account_id = %d AND submission_id IN ('
                . implode(', ', array_fill(0, count($ids), '%d')) . ') ORDER BY submission_id, charge_id',
            $this->items,
            $this->context->accountId,
            ...$ids
        );
        $items = [];
        foreach ($rows as $row) {
            $items[(int) $row['submission_id']][] = (int) $row['charge_id'];
        }
        return $items;
    }

    public function addEvent(
        int $submissionId,
        ?int $actorId,
        string $actorRole,
        string $action,
        ?string $reasonCode,
        ?string $note,
        array $snapshot,
        DateTimeImmutable $now
    ): void {
        $this->insert($this->events, [
            'submission_id' => $submissionId,
            'actor_id' => $actorId,
            'actor_role' => $actorRole,
            'action' => $action,
            'reason_code' => $reasonCode,
            'note' => $note,
            'snapshot' => json_encode(
                (object) $snapshot,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ),
            'created_at' => self::time($now),
        ]);
    }

    public function events(int $submissionId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT id, submission_id, actor_id, actor_role, action, reason_code, note, snapshot, created_at'
                . ' FROM %i WHERE account_id = %d AND submission_id = %d ORDER BY id',
            $this->events,
            $this->context->accountId,
            $submissionId
        );
        $utc = new DateTimeZone('UTC');
        return array_map(static function (array $row) use ($utc): SubmissionEvent {
            $snapshot = json_decode((string) $row['snapshot'], true, 64, JSON_THROW_ON_ERROR);
            /** @var array<string, mixed> $snapshot */
            $snapshot = is_array($snapshot) ? $snapshot : [];
            return new SubmissionEvent(
                (int) $row['id'],
                (int) $row['submission_id'],
                $row['actor_id'] === null ? null : (int) $row['actor_id'],
                (string) $row['actor_role'],
                (string) $row['action'],
                $row['reason_code'] === null ? null : (string) $row['reason_code'],
                $row['note'] === null ? null : (string) $row['note'],
                $snapshot,
                new DateTimeImmutable((string) $row['created_at'], $utc)
            );
        }, $rows);
    }

    public function search(?int $renterId, array $statuses, int $offset, int $limit): array
    {
        [$where, $params] = $this->filter($renterId, $statuses);
        $total = (int) $this->db->fetchValue('SELECT COUNT(*) FROM %i WHERE ' . $where, $this->table, ...$params);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE ' . $where . ' ORDER BY created_at DESC, id DESC'
                . ' LIMIT %d OFFSET %d',
            $this->table,
            ...[...$params, $limit, $offset]
        );
        return [array_map(self::submission(...), $rows), $total];
    }

    public function ofRenter(int $renterId, array $statuses): array
    {
        [$where, $params] = $this->filter($renterId, $statuses);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE ' . $where . ' ORDER BY paid_on, id',
            $this->table,
            ...$params
        );
        return array_map(self::submission(...), $rows);
    }

    public function looksDuplicate(Submission $submission): bool
    {
        $reference = $submission->reference();
        if ($reference === null) {
            return false;
        }
        $amount = $submission->amount();
        $open = [SubmissionStatus::Pending->value, SubmissionStatus::ClarificationRequested->value];
        $submissions = $this->db->fetchValue(
            'SELECT 1 FROM %i WHERE account_id = %d AND reference = %s AND claimed_amount = %d AND currency = %s'
                . ' AND method = %s AND id <> %d AND status IN (%s, %s) LIMIT 1',
            $this->table,
            $this->context->accountId,
            $reference,
            $amount->amount,
            $amount->currency,
            $submission->method()->value,
            $submission->id,
            ...$open
        );
        if ($submissions !== null) {
            return true;
        }
        $payments = $this->db->fetchValue(
            'SELECT 1 FROM %i WHERE account_id = %d AND reference = %s AND amount = %d AND currency = %s'
                . ' AND method = %s AND kind = %s AND direction = %s'
                . ' AND (source_submission_id IS NULL OR source_submission_id <> %d) LIMIT 1',
            $this->transactions,
            $this->context->accountId,
            $reference,
            $amount->amount,
            $amount->currency,
            $submission->method()->value,
            TransactionKind::Payment->value,
            TransactionDirection::In->value,
            $submission->id
        );
        return $payments !== null;
    }

    /**
     * @param list<SubmissionStatus> $statuses
     * @return array{0: string, 1: list<int|string>}
     */
    private function filter(?int $renterId, array $statuses): array
    {
        $where = 'account_id = %d';
        $params = [$this->context->accountId];
        if ($renterId !== null) {
            $where .= ' AND renter_id = %d';
            $params[] = $renterId;
        }
        if ($statuses !== []) {
            $where .= ' AND status IN (' . implode(', ', array_fill(0, count($statuses), '%s')) . ')';
            foreach ($statuses as $status) {
                $params[] = $status->value;
            }
        }
        return [$where, $params];
    }

    /** @param array<string, mixed> $row */
    private static function submission(array $row): Submission
    {
        $utc = new DateTimeZone('UTC');
        return new Submission(
            (int) $row['id'],
            (string) $row['public_id'],
            (int) $row['renter_id'],
            SubmissionStatus::from((string) $row['status']),
            new Money((int) $row['claimed_amount'], (string) $row['currency']),
            new LocalDate((string) $row['paid_on']),
            PaymentMethod::from((string) $row['method']),
            $row['reference'] === null ? null : (string) $row['reference'],
            $row['note'] === null ? null : (string) $row['note'],
            $row['transaction_id'] === null ? null : (int) $row['transaction_id'],
            $row['decided_by'] === null ? null : (int) $row['decided_by'],
            $row['decided_at'] === null ? null : new DateTimeImmutable((string) $row['decided_at'], $utc),
            $row['created_by'] === null ? null : (int) $row['created_by'],
            new DateTimeImmutable((string) $row['created_at'], $utc),
            new DateTimeImmutable((string) $row['updated_at'], $utc)
        );
    }

    private static function time(DateTimeImmutable $now): string
    {
        return $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
