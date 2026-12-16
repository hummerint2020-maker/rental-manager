<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\DbException;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Application\DepositTransfers;

final class WpdbDepositTransfers extends TenantRepository implements DepositTransfers
{
    private const DUPLICATE_KEY = 1062;

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table
    ) {
        parent::__construct($db, $context);
    }

    public function from(int $toContractId): ?int
    {
        $id = $this->db->fetchValue(
            'SELECT from_contract_id FROM %i WHERE account_id = %d AND to_contract_id = %d',
            $this->table,
            $this->context->accountId,
            $toContractId
        );
        return $id === null ? null : (int) $id;
    }

    public function to(int $fromContractId): ?int
    {
        $id = $this->db->fetchValue(
            'SELECT to_contract_id FROM %i WHERE account_id = %d AND from_contract_id = %d',
            $this->table,
            $this->context->accountId,
            $fromContractId
        );
        return $id === null ? null : (int) $id;
    }

    public function all(): array
    {
        $map = [];
        foreach (
            $this->db->fetchAll(
                'SELECT from_contract_id, to_contract_id FROM %i WHERE account_id = %d ORDER BY id',
                $this->table,
                $this->context->accountId
            ) as $row
        ) {
            $map[(int) $row['from_contract_id']] = (int) $row['to_contract_id'];
        }
        return $map;
    }

    public function record(int $fromContractId, int $toContractId, ?int $createdBy, DateTimeImmutable $now): void
    {
        $stamp = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        try {
            $this->insert($this->table, [
                'from_contract_id' => $fromContractId,
                'to_contract_id' => $toContractId,
                'created_by' => $createdBy,
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);
        } catch (DbException $error) {
            if ($error->getCode() === self::DUPLICATE_KEY) {
                throw new Conflict(
                    'deposit_already_transferred',
                    'This deposit already moved to another contract.',
                    [],
                    $error
                );
            }
            throw $error;
        }
    }
}
