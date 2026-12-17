<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Leasing\Domain\Contract;
use RentalManager\Modules\Leasing\Domain\ContractTerms;

/** Port: the context account's contracts. */
interface ContractStore
{
    public function add(
        ContractTerms $terms,
        ?int $renewsContractId,
        ?int $createdBy,
        DateTimeImmutable $now
    ): Contract;

    public function find(string $publicId, bool $forUpdate = false): ?Contract;

    public function findById(int $id): ?Contract;

    /**
     * Several contracts of the account in one read; unknown ids are left out.
     *
     * @param list<int> $ids
     * @return array<int, Contract> by id
     */
    public function findByIds(array $ids): array;

    public function save(Contract $contract, DateTimeImmutable $now): void;

    /**
     * Whether another contract that holds the unit (active, or terminated with its termination day) covers any day
     * of [$start, $end].
     */
    public function overlaps(int $unitId, LocalDate $start, LocalDate $end, int $exceptId): bool;

    /** The live renewal of a contract: one that renews it and is not discarded. */
    public function renewalOf(int $contractId): ?Contract;

    /**
     * @param list<int> $contractIds
     * @return list<int> those that have a live renewal
     */
    public function renewed(array $contractIds): array;

    /**
     * A page of contracts, newest start first.
     *
     * @param list<string> $statuses stored statuses to include; empty for all
     * @return array{0: list<Contract>, 1: int} the page and the total
     */
    public function search(array $statuses, ?int $unitId, ?int $renterId, int $offset, int $limit): array;

    /**
     * Active contracts whose end date is one of $dates, for the expiry reminders.
     *
     * @param list<LocalDate> $dates
     * @return list<Contract>
     */
    public function activeEndingOn(array $dates): array;
}
