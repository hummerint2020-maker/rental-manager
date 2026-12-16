<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Application;

use DateTimeImmutable;
use RentalManager\Modules\Expenses\Domain\Expense;
use RentalManager\Modules\Expenses\Domain\ExpenseDetails;
use RentalManager\Modules\Expenses\Domain\ExpenseFilter;

/** Expenses of the current account; a deleted one is never found. */
interface ExpenseStore
{
    public function add(ExpenseDetails $details, ?int $chargeId, ?int $createdBy, DateTimeImmutable $now): Expense;

    public function find(string $publicId, bool $forUpdate = false): ?Expense;

    public function findById(int $id): ?Expense;

    public function save(Expense $expense, DateTimeImmutable $now): void;

    public function delete(Expense $expense, DateTimeImmutable $now): void;

    /**
     * A page of expenses, latest spent first, the total count and the sum of their amounts.
     *
     * @return array{0: list<Expense>, 1: int, 2: int}
     */
    public function search(ExpenseFilter $filter, int $offset, int $limit): array;
}
