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
use RentalManager\Modules\Leasing\Application\AmendmentStore;
use RentalManager\Modules\Leasing\Domain\Amendment;
use RuntimeException;

final class WpdbAmendments extends TenantRepository implements AmendmentStore
{
    private const COLUMNS = 'id, public_id, contract_id, effective_date, rent_amount, currency, charges_replaced, '
        . 'created_at';

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function add(
        int $contractId,
        LocalDate $effectiveDate,
        Money $rent,
        int $chargesReplaced,
        ?int $createdBy,
        DateTimeImmutable $now
    ): Amendment {
        $publicId = $this->ids->generate();
        $stamp = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $this->insert($this->table, [
            'public_id' => $publicId,
            'contract_id' => $contractId,
            'effective_date' => $effectiveDate->value,
            'rent_amount' => $rent->amount,
            'currency' => $rent->currency,
            'charges_replaced' => $chargesReplaced,
            'created_by' => $createdBy,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s',
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null
            ? throw new RuntimeException('The new amendment could not be read back.')
            : self::amendment($row);
    }

    public function ofContract(int $contractId): array
    {
        return array_map(self::amendment(...), $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND contract_id = %d ORDER BY id',
            $this->table,
            $this->context->accountId,
            $contractId
        ));
    }

    /** @param array<string, mixed> $row */
    private static function amendment(array $row): Amendment
    {
        return new Amendment(
            (int) $row['id'],
            (string) $row['public_id'],
            (int) $row['contract_id'],
            new LocalDate((string) $row['effective_date']),
            new Money((int) $row['rent_amount'], (string) $row['currency']),
            (int) $row['charges_replaced'],
            new DateTimeImmutable((string) $row['created_at'], new DateTimeZone('UTC'))
        );
    }
}
