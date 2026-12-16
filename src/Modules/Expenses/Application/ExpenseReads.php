<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Application;

use DateTimeInterface;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Api\ChargeRef;
use RentalManager\Modules\Billing\Api\ExpenseCharges;
use RentalManager\Modules\Billing\Api\PropertyUnit;
use RentalManager\Modules\Documents\Api\DocumentLinker;
use RentalManager\Modules\Expenses\Domain\Expense;
use RentalManager\Modules\Expenses\Domain\ExpenseFilter;
use RentalManager\Modules\Settings\Api\AccountRules;

/** The expense board and one expense (PLAN T7.2), with the unit, the renter's charge and the invoices. */
final class ExpenseReads
{
    public function __construct(
        private readonly ExpenseStore $expenses,
        private readonly ExpenseCharges $billing,
        private readonly DocumentLinker $documents,
        private readonly AccountRules $rules
    ) {
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: int, 2: array{amount: int, currency: string}}
     */
    public function list(
        ?string $unitPublicId,
        ?string $category,
        ?string $responsibility,
        ?LocalDate $from,
        ?LocalDate $to,
        bool $archived,
        int $offset,
        int $limit
    ): array {
        $unitId = null;
        if ($unitPublicId !== null) {
            $unit = $this->billing->unit($unitPublicId) ?? throw ValidationFailed::fields(['unit_id' => 'not_found']);
            $unitId = $unit->id;
        }
        [$found, $total, $sum] = $this->expenses->search(
            new ExpenseFilter($unitId, $category, $responsibility, $from, $to, $archived),
            $offset,
            $limit
        );
        $units = $this->billing->units(array_map(
            static fn (Expense $expense): int => $expense->details()->unitId,
            $found
        ));
        $charges = $this->billing->charges(array_values(array_filter(array_map(
            static fn (Expense $expense): ?int => $expense->chargeId(),
            $found
        ))));
        $items = array_map(
            fn (Expense $expense): array => $this->view($expense, $units, $charges, false),
            $found
        );
        return [$items, $total, self::money(new Money($sum, $this->rules->current()->currency))];
    }

    /** @return array<string, mixed> */
    public function show(string $publicId): array
    {
        $expense = $this->expenses->find($publicId) ?? throw new NotFound('not_found', 'Expense not found.');
        return $this->of($expense);
    }

    /** @return array<string, mixed> */
    public function of(Expense $expense): array
    {
        $chargeId = $expense->chargeId();
        return $this->view(
            $expense,
            $this->billing->units([$expense->details()->unitId]),
            $chargeId === null ? [] : $this->billing->charges([$chargeId]),
            true
        );
    }

    /**
     * @param array<int, PropertyUnit> $units
     * @param array<int, ChargeRef> $charges
     * @return array<string, mixed>
     */
    private function view(Expense $expense, array $units, array $charges, bool $full): array
    {
        $details = $expense->details();
        $unit = $units[$details->unitId] ?? null;
        $charge = $expense->chargeId() === null ? null : ($charges[$expense->chargeId()] ?? null);
        $view = [
            'id' => $expense->publicId,
            'unit' => $unit === null ? null : ['id' => $unit->publicId, 'name' => $unit->name],
            'spent_on' => $details->spentOn->value,
            'category' => $details->category->value,
            'amount' => self::money($details->amount),
            'supplier' => $details->supplier,
            'method' => $details->method?->value,
            'responsibility' => $details->responsibility->value,
            'charge' => $charge === null ? null : [
                'id' => $charge->publicId,
                'type' => $charge->type,
                'status' => $charge->status,
                'amount' => self::money($charge->amount),
                'paid' => self::money($charge->paid),
                'due_date' => $charge->dueDate->value,
            ],
            'archived_at' => $expense->archivedAt()?->format(DateTimeInterface::ATOM),
        ];
        if ($full) {
            $view['note'] = $details->note;
            $view['documents'] = array_map(
                static fn ($document): array => ['id' => $document->id, 'type' => $document->type],
                $this->documents->attachedTo(Expenses::OWNER_TYPE, $expense->id)
            );
            $view['created_at'] = $expense->createdAt->format(DateTimeInterface::ATOM);
            $view['updated_at'] = $expense->updatedAt->format(DateTimeInterface::ATOM);
        }
        return $view;
    }

    /** @return array{amount: int, currency: string} */
    private static function money(Money $money): array
    {
        return ['amount' => $money->amount, 'currency' => $money->currency];
    }
}
