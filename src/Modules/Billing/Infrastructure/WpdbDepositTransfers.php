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

    public function __construct(Connection $db, AccountContext $context, private readonly string $table)
    {
        parent::__construct($db, $context);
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
