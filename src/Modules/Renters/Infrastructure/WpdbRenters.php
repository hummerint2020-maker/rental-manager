<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Renters\Application\RenterStore;
use RentalManager\Modules\Renters\Domain\EmergencyContact;
use RentalManager\Modules\Renters\Domain\Renter;
use RentalManager\Modules\Renters\Domain\RenterDetails;
use RentalManager\Modules\Renters\Domain\RenterFilter;
use RuntimeException;

final class WpdbRenters extends TenantRepository implements RenterStore
{
    private const COLUMNS = 'id, public_id, party_type, full_name, mobile, email, id_number_enc, id_number_last4, '
        . 'employer, emergency_contact, archived_at, created_at, updated_at';

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function add(RenterDetails $details, ?string $idSealed, ?string $idLast4, DateTimeImmutable $now): Renter
    {
        $publicId = $this->ids->generate();
        $stamp = self::time($now);
        $this->insert($this->table, ['public_id' => $publicId] + self::columns($details) + [
            'id_number_enc' => $idSealed,
            'id_number_last4' => $idLast4,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
        return $this->find($publicId) ?? throw new RuntimeException('The new renter could not be read back.');
    }

    public function find(string $publicId, bool $forUpdate = false): ?Renter
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s'
                . ($forUpdate ? ' FOR UPDATE' : ''),
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::renter($row);
    }

    public function findById(int $id): ?Renter
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND id = %d',
            $this->table,
            $this->context->accountId,
            $id
        );
        return $row === null ? null : self::renter($row);
    }

    public function change(Renter $renter, RenterDetails $details, DateTimeImmutable $now): void
    {
        $this->write($renter, self::columns($details) + ['updated_at' => self::time($now)]);
    }

    public function setIdNumber(Renter $renter, ?string $sealed, ?string $last4, DateTimeImmutable $now): void
    {
        $this->write($renter, [
            'id_number_enc' => $sealed,
            'id_number_last4' => $last4,
            'updated_at' => self::time($now),
        ]);
    }

    public function setArchivedAt(Renter $renter, ?DateTimeImmutable $archivedAt, DateTimeImmutable $now): void
    {
        $this->write($renter, [
            'archived_at' => $archivedAt === null ? null : self::time($archivedAt),
            'updated_at' => self::time($now),
        ]);
    }

    public function search(RenterFilter $filter, ?int $onlyId, int $offset, int $limit): array
    {
        $where = ' WHERE account_id = %d AND archived_at IS ' . ($filter->archived ? 'NOT NULL' : 'NULL');
        $params = [$this->table, $this->context->accountId];
        if ($onlyId !== null) {
            $where .= ' AND id = %d';
            $params[] = $onlyId;
        }
        if ($filter->partyType !== null) {
            $where .= ' AND party_type = %s';
            $params[] = $filter->partyType;
        }
        if ($filter->search !== null) {
            $like = '%' . addcslashes($filter->search, '\\%_') . '%';
            $where .= ' AND (full_name LIKE %s OR mobile LIKE %s OR email LIKE %s)';
            array_push($params, $like, $like, $like);
        }
        $total = (int) $this->db->fetchValue('SELECT COUNT(*) FROM %i' . $where, ...$params);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i' . $where . ' ORDER BY full_name, id LIMIT %d OFFSET %d',
            ...[...$params, $limit, $offset]
        );
        return [array_map(self::renter(...), $rows), $total];
    }

    /** @param array<string, int|string|null> $columns */
    private function write(Renter $renter, array $columns): void
    {
        if ($this->update($this->table, $columns, $renter->id) !== 1) {
            throw new RuntimeException('The renter could not be saved.');
        }
    }

    /** @return array<string, string|null> */
    private static function columns(RenterDetails $details): array
    {
        $contact = $details->emergencyContact?->toArray();
        return [
            'party_type' => $details->partyType,
            'full_name' => $details->fullName,
            'mobile' => $details->mobile,
            'email' => $details->email,
            'employer' => $details->employer,
            'emergency_contact' => $contact === null
                ? null
                : json_encode($contact, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ];
    }

    /** @param array<string, mixed> $row */
    private static function renter(array $row): Renter
    {
        $utc = new DateTimeZone('UTC');
        $contact = null;
        if ($row['emergency_contact'] !== null) {
            /** @var array{name?: ?string, mobile?: ?string, relation?: ?string} $data */
            $data = json_decode((string) $row['emergency_contact'], true, 4, JSON_THROW_ON_ERROR);
            $contact = new EmergencyContact($data['name'] ?? null, $data['mobile'] ?? null, $data['relation'] ?? null);
        }
        $optional = static fn (string $key): ?string => $row[$key] === null ? null : (string) $row[$key];
        return new Renter(
            (int) $row['id'],
            (string) $row['public_id'],
            new RenterDetails(
                (string) $row['party_type'],
                (string) $row['full_name'],
                $optional('mobile'),
                $optional('email'),
                $optional('employer'),
                $contact
            ),
            $optional('id_number_enc'),
            $optional('id_number_last4'),
            $row['archived_at'] === null ? null : new DateTimeImmutable((string) $row['archived_at'], $utc),
            new DateTimeImmutable((string) $row['created_at'], $utc),
            new DateTimeImmutable((string) $row['updated_at'], $utc)
        );
    }

    private static function time(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
