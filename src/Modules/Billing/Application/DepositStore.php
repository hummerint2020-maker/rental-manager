<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Modules\Billing\Domain\Deposit\DepositSettlement;

/** Deposit settlements of the current account and the sums held deposits are read from. */
interface DepositStore
{
    /**
     * Starts a draft settlement for the contract.
     *
     * @throws Conflict settlement_exists when the contract already has a draft or finalized settlement
     */
    public function open(
        int $contractId,
        int $renterId,
        string $currency,
        ?int $createdBy,
        DateTimeImmutable $now
    ): DepositSettlement;

    /** A settlement with its lines; with $forUpdate the settlement and its lines are locked. */
    public function find(string $publicId, bool $forUpdate = false): ?DepositSettlement;

    /** The contract's draft or finalized settlement, if any. */
    public function current(int $contractId): ?DepositSettlement;

    /**
     * The draft or finalized settlements of the given contracts.
     *
     * @param list<int> $contractIds
     * @return array<int, DepositSettlement> by contract id
     */
    public function currentOf(array $contractIds): array;

    /** Stores the settlement's fields and replaces its lines. */
    public function save(DepositSettlement $settlement): void;

    /**
     * What each contract holds on its own (DOMAIN §12), before transfers to renewals: live allocations to its
     * deposit charges less posted deposit applications and deposit refunds tied to it. Only contracts with any of
     * these are listed; null lists every such contract of the account.
     *
     * @param list<int>|null $contractIds
     * @return array<int, array{renter_id: int, amount: int}> by contract id
     */
    public function heldByContract(?array $contractIds): array;
}
