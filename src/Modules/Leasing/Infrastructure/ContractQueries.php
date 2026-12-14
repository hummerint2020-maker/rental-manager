<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Infrastructure;

use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Leasing\Api\Query\RenterContracts;
use RentalManager\Modules\Leasing\Api\Query\UnitOccupancy;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * Contract facts for Units and Renters (DOMAIN §5). A contract holds its unit while it is active, or terminated
 * and not yet past its termination day.
 */
final class ContractQueries implements UnitOccupancy, RenterContracts
{
    private const HOLDS = "(status = 'active' OR (status = 'terminated' AND termination_date >= %s))";

    private readonly string $table;

    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        TablePrefix $prefix,
        private readonly AccountRules $rules,
        private readonly Clock $clock
    ) {
        $this->table = $prefix->table('contracts');
    }

    public function occupied(): array
    {
        $today = $this->today()->value;
        $rows = $this->db->fetchAll(
            'SELECT unit_id, start_date FROM %i WHERE account_id = %d AND ' . self::HOLDS
                . ' AND COALESCE(termination_date, end_date) >= %s ORDER BY unit_id, start_date',
            $this->table,
            $this->context->accountId,
            $today,
            $today
        );
        $occupied = [];
        foreach ($rows as $row) {
            $unit = (int) $row['unit_id'];
            if ((string) $row['start_date'] <= $today) {
                $occupied[$unit] = self::RENTED;
            } elseif (!isset($occupied[$unit])) {
                $occupied[$unit] = self::RESERVED;
            }
        }
        return $occupied;
    }

    public function hasActiveContract(int $unitId): bool
    {
        return $this->db->fetchValue(
            'SELECT id FROM %i WHERE account_id = %d AND unit_id = %d AND ' . self::HOLDS . ' LIMIT 1',
            $this->table,
            $this->context->accountId,
            $unitId,
            $this->today()->value
        ) !== null;
    }

    public function unitsOfRenter(int $renterId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT DISTINCT unit_id FROM %i WHERE account_id = %d AND renter_id = %d"
                . " AND status IN ('active', 'ended', 'terminated') ORDER BY unit_id",
            $this->table,
            $this->context->accountId,
            $renterId
        );
        return array_map(static fn (array $row): int => (int) $row['unit_id'], $rows);
    }

    public function renterHasActiveContract(int $renterId): bool
    {
        return $this->db->fetchValue(
            'SELECT id FROM %i WHERE account_id = %d AND renter_id = %d AND ' . self::HOLDS . ' LIMIT 1',
            $this->table,
            $this->context->accountId,
            $renterId,
            $this->today()->value
        ) !== null;
    }

    private function today(): LocalDate
    {
        return $this->clock->today(new DateTimeZone($this->rules->current()->timezone));
    }
}
