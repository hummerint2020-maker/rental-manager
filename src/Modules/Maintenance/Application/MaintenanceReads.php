<?php

declare(strict_types=1);

namespace RentalManager\Modules\Maintenance\Application;

use DateTimeInterface;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Documents\Api\DocumentLinker;
use RentalManager\Modules\Documents\Api\DocumentRef;
use RentalManager\Modules\Expenses\Api\ExpenseUnit;
use RentalManager\Modules\Expenses\Api\MaintenanceExpenses;
use RentalManager\Modules\Maintenance\Domain\MaintenanceFilter;
use RentalManager\Modules\Maintenance\Domain\MaintenanceRequest;
use RentalManager\Modules\Maintenance\Domain\MaintenanceStatus;
use RentalManager\Modules\Maintenance\Domain\MaintenanceUpdate;

/**
 * The maintenance board and one request with its history and photos (PLAN T7.3). A renter sees only what they
 * reported; the expense a resolved request became is shown to staff only.
 */
final class MaintenanceReads
{
    public function __construct(
        private readonly MaintenanceStore $requests,
        private readonly MaintenanceExpenses $expenses,
        private readonly DocumentLinker $documents,
        private readonly AccountContext $context
    ) {
    }

    /**
     * @param string|null $status one status, "active" for every unfinished one, or null for all
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function list(?string $status, ?string $unitPublicId, int $offset, int $limit): array
    {
        $statuses = match ($status) {
            null => [],
            MaintenanceRequests::ACTIVE => [
                MaintenanceStatus::Open,
                MaintenanceStatus::Assigned,
                MaintenanceStatus::InProgress,
                MaintenanceStatus::Resolved,
            ],
            default => [MaintenanceStatus::from($status)],
        };
        $unitId = null;
        if ($unitPublicId !== null) {
            $unit = $this->expenses->unit($unitPublicId) ?? throw ValidationFailed::fields(['unit_id' => 'not_found']);
            $unitId = $unit->id;
        }
        $renter = $this->isRenter() ? ($this->context->renterId ?? 0) : null;
        [$found, $total] = $this->requests->search(new MaintenanceFilter($statuses, $unitId, $renter), $offset, $limit);
        $units = $this->expenses->units(array_values(array_unique(array_map(
            static fn (MaintenanceRequest $request): int => $request->unitId,
            $found
        ))));
        return [
            array_map(fn (MaintenanceRequest $request): array => $this->view($request, $units), $found),
            $total,
        ];
    }

    /** @return array<string, mixed> */
    public function show(string $publicId): array
    {
        $request = $this->requests->find($publicId);
        if ($request === null || ($this->isRenter() && $request->renterId !== $this->context->renterId)) {
            throw new NotFound('not_found', 'Maintenance request not found.');
        }
        $view = $this->view($request, $this->expenses->units([$request->unitId]));
        $view['description'] = $request->description;
        $view['documents'] = self::documents(
            $this->documents->attachedTo(MaintenanceRequests::REQUEST_OWNER, $request->id)
        );
        $view['updates'] = array_map(fn (MaintenanceUpdate $update): array => [
            'id' => $update->publicId,
            'author_type' => $update->authorType,
            'mine' => $update->authorId !== null && $update->authorId === $this->context->userId,
            'from' => $update->from?->value,
            'to' => $update->to?->value,
            'note' => $update->note,
            'documents' => self::documents(
                $this->documents->attachedTo(MaintenanceRequests::UPDATE_OWNER, $update->id)
            ),
            'created_at' => $update->createdAt->format(DateTimeInterface::ATOM),
        ], $this->requests->updates($request->id));
        if (!$this->isRenter()) {
            $expenseId = $request->expenseId();
            $link = $expenseId === null ? null : ($this->expenses->links([$expenseId])[$expenseId] ?? null);
            $view['expense'] = $link === null ? null : [
                'id' => $link->publicId,
                'amount' => ['amount' => $link->amount->amount, 'currency' => $link->amount->currency],
                'responsibility' => $link->responsibility,
            ];
        }
        return $view;
    }

    /** @return array{statuses: list<string>, responsibilities: list<string>, units: list<array<string, string>>} */
    public function options(): array
    {
        $units = $this->isRenter() ? $this->expenses->rentedUnits((int) $this->context->renterId) : [];
        return [
            'statuses' => MaintenanceStatus::values(),
            'responsibilities' => $this->isRenter() ? [] : $this->expenses->responsibilities(),
            'units' => array_map(
                static fn (ExpenseUnit $unit): array => ['id' => $unit->publicId, 'name' => $unit->name],
                $units
            ),
        ];
    }

    /**
     * @param array<int, ExpenseUnit> $units
     * @return array<string, mixed>
     */
    private function view(MaintenanceRequest $request, array $units): array
    {
        $unit = $units[$request->unitId] ?? null;
        return [
            'id' => $request->publicId,
            'unit' => $unit === null ? null : ['id' => $unit->publicId, 'name' => $unit->name],
            'title' => $request->title,
            'status' => $request->status()->value,
            'assignee' => $request->assignee(),
            'reporter_type' => $request->reporterType,
            'created_at' => $request->createdAt->format(DateTimeInterface::ATOM),
            'updated_at' => $request->updatedAt()->format(DateTimeInterface::ATOM),
            'resolved_at' => $request->resolvedAt()?->format(DateTimeInterface::ATOM),
            'closed_at' => $request->closedAt()?->format(DateTimeInterface::ATOM),
            'cancelled_at' => $request->cancelledAt()?->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param list<DocumentRef> $documents
     * @return list<array{id: string, type: string}>
     */
    private static function documents(array $documents): array
    {
        return array_map(
            static fn (DocumentRef $document): array => ['id' => $document->id, 'type' => $document->type],
            $documents
        );
    }

    private function isRenter(): bool
    {
        return $this->context->role === 'renter';
    }
}
