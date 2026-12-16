<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Application;

use DateTimeZone;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Api\ChargeRef;
use RentalManager\Modules\Billing\Api\ExpenseCharges;
use RentalManager\Modules\Documents\Api\DocumentLinker;
use RentalManager\Modules\Expenses\Domain\Expense;
use RentalManager\Modules\Expenses\Domain\ExpenseCategory;
use RentalManager\Modules\Expenses\Domain\ExpenseDetails;
use RentalManager\Modules\Expenses\Domain\ExpenseMethod;
use RentalManager\Modules\Expenses\Domain\Responsibility;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * Records, edits, archives and deletes expenses (PLAN T7.2, DOMAIN §14). An expense the renter pays becomes one
 * utility or maintenance charge on the unit's active contract. Once something is paid on that charge, what it
 * bills can't change and the expense can't be deleted (409 expense_charge_paid); archive it instead.
 */
final class Expenses
{
    public const OWNER_TYPE = 'expense';
    public const DOCUMENT_TYPE = 'expense_invoice';

    public function __construct(
        private readonly UnitOfWork $work,
        private readonly ExpenseStore $expenses,
        private readonly ExpenseCharges $billing,
        private readonly DocumentLinker $documents,
        private readonly AuditLog $audit,
        private readonly EventRecorder $events,
        private readonly AccountRules $rules,
        private readonly AccountContext $context,
        private readonly Clock $clock
    ) {
    }

    public function create(ExpenseInput $input): string
    {
        return $this->work->run(fn (): string => $this->record($input)->publicId);
    }

    /**
     * Records an expense inside the caller's unit of work: Maintenance resolving a request with a cost (PLAN T7.3)
     * runs this within its own transaction.
     */
    public function record(ExpenseInput $input): Expense
    {
        $details = $this->details($input, null);
        $charge = $this->bill($details);
        $expense = $this->expenses->add($details, $charge?->id, $this->context->userId, $this->clock->now());
        $this->attach($expense, $input->documentId);
        $this->audit->record('expense.created', 'expense', $expense->id, [], self::snapshot($expense));
        $this->events->record('expense.created', [
            'expense_id' => $expense->publicId,
            'unit_id' => $input->unitId,
            'category' => $details->category->value,
            'amount' => $details->amount->amount,
            'currency' => $details->amount->currency,
            'charge_id' => $charge?->publicId,
        ]);
        return $expense;
    }

    public function update(string $publicId, ExpenseInput $input): string
    {
        return $this->work->run(function () use ($publicId, $input): string {
            $expense = $this->load($publicId, true);
            $before = self::snapshot($expense);
            $details = $this->details($input, $expense->details());
            $chargeId = $expense->chargeId();
            if ($details->billsDifferentlyFrom($expense->details())) {
                $this->withdrawCharge($expense);
                $chargeId = $this->bill($details)?->id;
            }
            $expense->change($details, $chargeId);
            $this->expenses->save($expense, $this->clock->now());
            $this->attach($expense, $input->documentId);
            $this->audit->record('expense.updated', 'expense', $expense->id, $before, self::snapshot($expense));
            return $expense->publicId;
        });
    }

    public function delete(string $publicId): void
    {
        $this->work->run(function () use ($publicId): void {
            $expense = $this->load($publicId, true);
            $this->withdrawCharge($expense);
            $this->expenses->delete($expense, $this->clock->now());
            $this->audit->record('expense.deleted', 'expense', $expense->id, self::snapshot($expense), []);
            $this->events->record('expense.deleted', ['expense_id' => $expense->publicId]);
        });
    }

    public function archive(string $publicId): string
    {
        return $this->work->run(function () use ($publicId): string {
            $expense = $this->load($publicId, true);
            if ($expense->archivedAt() === null) {
                $now = $this->clock->now();
                $expense->archive($now);
                $this->expenses->save($expense, $now);
                $this->audit->record('expense.archived', 'expense', $expense->id, ['archived' => false], [
                    'archived' => true,
                ]);
            }
            return $expense->publicId;
        });
    }

    public function restore(string $publicId): string
    {
        return $this->work->run(function () use ($publicId): string {
            $expense = $this->load($publicId, true);
            if ($expense->archivedAt() !== null) {
                $expense->restore();
                $this->expenses->save($expense, $this->clock->now());
                $this->audit->record('expense.restored', 'expense', $expense->id, ['archived' => true], [
                    'archived' => false,
                ]);
            }
            return $expense->publicId;
        });
    }

    private function load(string $publicId, bool $forUpdate): Expense
    {
        return $this->expenses->find($publicId, $forUpdate) ?? throw new NotFound('not_found', 'Expense not found.');
    }

    /** Checks the form against the account; an archived unit is accepted only when the expense already had it. */
    private function details(ExpenseInput $input, ?ExpenseDetails $before): ExpenseDetails
    {
        $rules = $this->rules->current();
        $errors = [];
        $unit = $this->billing->unit($input->unitId);
        if ($unit === null) {
            $errors['unit_id'] = 'not_found';
        } elseif ($unit->archived && $unit->id !== $before?->unitId) {
            $errors['unit_id'] = 'not_allowed';
        }
        if ($input->spentOn->compare($this->clock->today(new DateTimeZone($rules->timezone))) > 0) {
            $errors['spent_on'] = 'too_large';
        }
        if ($input->amount->currency !== $rules->currency) {
            $errors['amount'] = 'currency_mismatch';
        }
        if ($errors !== [] || $unit === null) {
            ksort($errors);
            throw ValidationFailed::fields($errors);
        }
        return new ExpenseDetails(
            $unit->id,
            $input->spentOn,
            ExpenseCategory::from($input->category),
            $input->amount,
            $input->supplier,
            $input->method === null ? null : ExpenseMethod::from($input->method),
            $input->note,
            Responsibility::from($input->responsibility)
        );
    }

    /** The renter's charge for an expense they pay, due today; nothing for the owner's or a shared expense. */
    private function bill(ExpenseDetails $details): ?ChargeRef
    {
        if ($details->responsibility !== Responsibility::Renter) {
            return null;
        }
        $charge = $this->billing->chargeUnit(
            $details->unitId,
            $details->spentOn,
            $details->category->chargeType(),
            $details->amount,
            $this->clock->today(new DateTimeZone($this->rules->current()->timezone)),
            null
        );
        if ($charge === null) {
            throw ValidationFailed::fields(['responsibility' => 'no_active_contract']);
        }
        return $charge;
    }

    /** Cancels the expense's unpaid charge; one with money on it (or waived) blocks the change. */
    private function withdrawCharge(Expense $expense): void
    {
        $chargeId = $expense->chargeId();
        if ($chargeId === null) {
            return;
        }
        $charge = $this->billing->charges([$chargeId])[$chargeId] ?? null;
        if ($charge === null || $charge->status === 'cancelled') {
            return;
        }
        if ($charge->status !== 'open' || $charge->paid->amount > 0) {
            throw new Conflict(
                'expense_charge_paid',
                'The renter\'s charge for this expense has payments, so it can\'t change. Archive it instead.'
            );
        }
        $this->billing->cancel($chargeId);
    }

    private function attach(Expense $expense, ?string $documentId): void
    {
        if ($documentId !== null) {
            $this->documents->attach($documentId, self::OWNER_TYPE, $expense->id, null, true, self::DOCUMENT_TYPE);
        }
    }

    /** @return array<string, int|string|null> */
    private static function snapshot(Expense $expense): array
    {
        $details = $expense->details();
        return [
            'unit_id' => $details->unitId,
            'spent_on' => $details->spentOn->value,
            'category' => $details->category->value,
            'amount' => $details->amount->amount,
            'currency' => $details->amount->currency,
            'supplier' => $details->supplier,
            'method' => $details->method?->value,
            'responsibility' => $details->responsibility->value,
            'charge_id' => $expense->chargeId(),
        ];
    }

    /** @return list<string> */
    public static function categories(): array
    {
        return ExpenseCategory::values();
    }

    /** @return list<string> */
    public static function methods(): array
    {
        return ExpenseMethod::values();
    }

    /** @return list<string> */
    public static function responsibilities(): array
    {
        return Responsibility::values();
    }
}
