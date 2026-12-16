<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\ChargeDraft;

/** Charges of the current account. Writes run inside the caller's unit of work. */
interface ChargeStore
{
    /** @throws Conflict charge_already_exists when the contract already has a live charge of this type and period */
    public function add(ChargeDraft $draft, ?int $createdBy, DateTimeImmutable $now): Charge;

    public function find(string $publicId, bool $forUpdate = false): ?Charge;

    /**
     * Every charge of the contract, oldest first (ascending id, the locking order).
     *
     * @return list<Charge>
     */
    public function ofContract(int $contractId, bool $forUpdate = false): array;

    /**
     * The given charges, without locks, by ascending id.
     *
     * @param list<int> $ids
     * @return list<Charge>
     */
    public function byIds(array $ids): array;

    /**
     * A page of charges, oldest due date first, with the total count.
     *
     * @param list<string> $statuses empty for all
     * @return array{list<Charge>, int}
     */
    public function search(?int $renterId, ?int $contractId, array $statuses, int $offset, int $limit): array;

    /**
     * Locks the given charges and, when a renter is given, that renter's open charges, in ascending id order.
     *
     * @param list<int> $ids
     * @return list<Charge>
     */
    public function lock(array $ids, ?int $openOfRenter = null): array;

    /** Writes the charge's status, amount, period end, paid amount and waive or cancel details. */
    public function save(Charge $charge, ?int $actor, DateTimeImmutable $now): void;

    /**
     * Open charges of the type due on the day, for the due-soon and due-today reminders.
     *
     * @return list<Charge>
     */
    public function dueOn(string $type, LocalDate $day): array;

    /**
     * Open charges of the type whose first overdue day is $day (the day after due date plus grace days).
     *
     * @return list<Charge>
     */
    public function overdueFrom(string $type, LocalDate $day): array;

    /**
     * Open contract rent charges past due date plus grace days on $today that have no first-stage late fee yet,
     * by ascending id after $afterId (DOMAIN §13).
     *
     * @return list<Charge>
     */
    public function withoutLateFee(LocalDate $today, int $afterId, int $limit): array;
}
