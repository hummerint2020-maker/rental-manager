<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Leasing\Application\OpeningStore;
use RentalManager\Modules\Leasing\Domain\OpeningBalance;

final class WpdbOpenings extends TenantRepository implements OpeningStore
{
    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table
    ) {
        parent::__construct($db, $context);
    }

    public function of(int $contractId, string $currency): ?OpeningBalance
    {
        $payload = $this->db->fetchValue(
            'SELECT payload FROM %i WHERE account_id = %d AND contract_id = %d',
            $this->table,
            $this->context->accountId,
            $contractId
        );
        if ($payload === null) {
            return null;
        }
        $stored = json_decode($payload, true, 8, JSON_THROW_ON_ERROR);
        return is_array($stored) ? OpeningBalance::fromArray($stored, $currency) : null;
    }

    public function put(int $contractId, OpeningBalance $opening, ?int $actor, DateTimeImmutable $now): void
    {
        $this->db->execute(
            'DELETE FROM %i WHERE account_id = %d AND contract_id = %d',
            $this->table,
            $this->context->accountId,
            $contractId
        );
        if ($opening->isEmpty()) {
            return;
        }
        $stamp = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $this->insert($this->table, [
            'contract_id' => $contractId,
            'payload' => json_encode($opening->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_by' => $actor,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
    }
}
