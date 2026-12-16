<?php

declare(strict_types=1);

namespace RentalManager\Modules\Maintenance\Application;

use DateTimeZone;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Documents\Api\DocumentLinker;
use RentalManager\Modules\Expenses\Api\ExpenseUnit;
use RentalManager\Modules\Expenses\Api\MaintenanceExpenses;
use RentalManager\Modules\Maintenance\Domain\MaintenanceRequest;
use RentalManager\Modules\Maintenance\Domain\MaintenanceStatus;
use RentalManager\Modules\Maintenance\Domain\MaintenanceUpdate;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * Maintenance requests (PLAN T7.3, DOMAIN §14). Staff and renters report them (a renter only on a unit they hold
 * under an active contract) and add notes with photos; staff assign, start, resolve, close or cancel them.
 * Resolving with a cost records a maintenance expense through Expenses, in the same transaction.
 */
final class MaintenanceRequests
{
    public const REQUEST_OWNER = 'maintenance_request';
    public const UPDATE_OWNER = 'maintenance_update';
    public const PHOTO_TYPE = 'maintenance_photo';
    public const TITLE_MAX = MaintenanceRequest::TITLE_MAX;
    public const DESCRIPTION_MAX = MaintenanceRequest::DESCRIPTION_MAX;
    public const ASSIGNEE_MAX = MaintenanceRequest::ASSIGNEE_MAX;
    public const NOTE_MAX = MaintenanceUpdate::NOTE_MAX;
    public const PHOTOS_MAX = MaintenanceUpdate::PHOTOS_MAX;
    /** A board filter for every request still being worked on. */
    public const ACTIVE = 'active';

    public function __construct(
        private readonly UnitOfWork $work,
        private readonly MaintenanceStore $requests,
        private readonly MaintenanceExpenses $expenses,
        private readonly DocumentLinker $documents,
        private readonly AuditLog $audit,
        private readonly EventRecorder $events,
        private readonly AccountRules $rules,
        private readonly AccountContext $context,
        private readonly Clock $clock
    ) {
    }

    /** @param list<string> $photoIds */
    public function create(?string $unitPublicId, string $title, ?string $description, array $photoIds): string
    {
        $unit = $this->unitFor($unitPublicId);
        $renter = $this->renterId();
        return $this->work->run(function () use ($unit, $title, $description, $photoIds, $renter): string {
            $now = $this->clock->now();
            $request = $this->requests->add(
                $unit->id,
                $renter,
                $title,
                $description,
                $this->context->userId,
                $this->actor(),
                $now
            );
            $this->requests->addUpdate(
                $request->id,
                $this->context->userId,
                $this->actor(),
                null,
                MaintenanceStatus::Open,
                null,
                $now
            );
            $this->attach($photoIds, self::REQUEST_OWNER, $request->id, $request);
            $this->audit->record('maintenance.created', 'maintenance_request', $request->id, [], [
                'unit_id' => $unit->id,
                'title' => $title,
                'reporter_type' => $this->actor(),
            ]);
            $this->events->record('maintenance.created', [
                'request_id' => $request->publicId,
                'unit_id' => $unit->publicId,
                'reporter_type' => $this->actor(),
                'renter_ref' => $request->renterId,
                'title' => $request->title,
            ]);
            return $request->publicId;
        });
    }

    /**
     * A note, photos or both; closed and cancelled requests take none.
     *
     * @param list<string> $photoIds
     */
    public function comment(string $publicId, ?string $note, array $photoIds): string
    {
        if ($note === null && $photoIds === []) {
            throw ValidationFailed::fields(['note' => 'required']);
        }
        return $this->work->run(function () use ($publicId, $note, $photoIds): string {
            $request = $this->load($publicId);
            $now = $this->clock->now();
            $request->touch($now);
            $this->requests->save($request);
            $update = $this->requests->addUpdate(
                $request->id,
                $this->context->userId,
                $this->actor(),
                null,
                null,
                $note,
                $now
            );
            $this->attach($photoIds, self::UPDATE_OWNER, $update->id, $request);
            $this->changed($request, 'note');
            return $request->publicId;
        });
    }

    public function assign(string $publicId, string $assignee, ?string $note): string
    {
        return $this->step($publicId, $note, function (MaintenanceRequest $request) use ($assignee): void {
            $request->assign($assignee, $this->clock->now());
        });
    }

    public function start(string $publicId, ?string $note): string
    {
        return $this->step($publicId, $note, function (MaintenanceRequest $request): void {
            $request->start($this->clock->now());
        });
    }

    /**
     * Resolves the request; with a cost, records a maintenance expense on the request's unit. The expense's
     * supplier defaults to the assignee and its date to today.
     */
    public function resolve(
        string $publicId,
        ?string $note,
        ?Money $cost,
        ?string $responsibility,
        ?LocalDate $spentOn,
        ?string $supplier
    ): string {
        if ($cost !== null && $responsibility === null) {
            throw ValidationFailed::fields(['responsibility' => 'required']);
        }
        return $this->step(
            $publicId,
            $note,
            function (MaintenanceRequest $request) use ($cost, $responsibility, $spentOn, $supplier): void {
                $request->ensureCanMoveTo(MaintenanceStatus::Resolved);
                $expense = null;
                if ($cost !== null && $responsibility !== null) {
                    $unit = $this->expenses->units([$request->unitId])[$request->unitId]
                        ?? throw new NotFound('not_found', 'The unit of this request is gone.');
                    try {
                        $expense = $this->expenses->record(
                            $unit->publicId,
                            $spentOn ?? $this->today(),
                            $cost,
                            $responsibility,
                            $supplier ?? $request->assignee(),
                            $request->title
                        );
                    } catch (ValidationFailed $failed) {
                        throw self::renamed($failed);
                    }
                }
                $request->resolve($expense?->id, $this->clock->now());
            }
        );
    }

    public function close(string $publicId, ?string $note): string
    {
        return $this->step($publicId, $note, function (MaintenanceRequest $request): void {
            $request->close($this->clock->now());
        });
    }

    public function cancel(string $publicId, string $reason): string
    {
        return $this->step($publicId, $reason, function (MaintenanceRequest $request): void {
            $request->cancel($this->clock->now());
        });
    }

    /** @return list<string> */
    public static function statuses(): array
    {
        return MaintenanceStatus::values();
    }

    /** @return list<string> */
    public function responsibilities(): array
    {
        return $this->expenses->responsibilities();
    }

    /** @param callable(MaintenanceRequest): void $change */
    private function step(string $publicId, ?string $note, callable $change): string
    {
        return $this->work->run(function () use ($publicId, $note, $change): string {
            $request = $this->load($publicId);
            $from = $request->status();
            $before = ['status' => $from->value, 'assignee' => $request->assignee()];
            $change($request);
            $this->requests->save($request);
            $this->requests->addUpdate(
                $request->id,
                $this->context->userId,
                $this->actor(),
                $from,
                $request->status(),
                $note,
                $this->clock->now()
            );
            $this->audit->record(
                'maintenance.' . $request->status()->value,
                'maintenance_request',
                $request->id,
                $before,
                ['status' => $request->status()->value, 'assignee' => $request->assignee()]
                    + ($request->expenseId() === null ? [] : ['expense_id' => $request->expenseId()])
            );
            $this->changed($request, $request->status()->value);
            return $request->publicId;
        });
    }

    private function changed(MaintenanceRequest $request, string $change): void
    {
        $unit = $this->expenses->units([$request->unitId])[$request->unitId] ?? null;
        $this->events->record('maintenance.updated', [
            'request_id' => $request->publicId,
            'unit_id' => $unit?->publicId,
            'status' => $request->status()->value,
            'change' => $change,
            'renter_ref' => $request->renterId,
            'title' => $request->title,
        ]);
    }

    /** A renter's request outside their own, or another account's, is not found. */
    private function load(string $publicId): MaintenanceRequest
    {
        $request = $this->requests->find($publicId, true);
        if ($request === null || ($this->isRenter() && $request->renterId !== $this->context->renterId)) {
            throw new NotFound('not_found', 'Maintenance request not found.');
        }
        return $request;
    }

    /** Staff report on any active unit; a renter on a unit they hold, chosen for them when they hold one. */
    private function unitFor(?string $publicId): ExpenseUnit
    {
        if ($this->isRenter()) {
            $units = $this->expenses->rentedUnits((int) $this->context->renterId);
            if ($publicId === null) {
                if (count($units) === 1) {
                    return $units[0];
                }
                throw ValidationFailed::fields(['unit_id' => $units === [] ? 'not_allowed' : 'required']);
            }
            foreach ($units as $unit) {
                if ($unit->publicId === $publicId) {
                    return $unit;
                }
            }
            throw ValidationFailed::fields(['unit_id' => 'not_found']);
        }
        if ($publicId === null) {
            throw ValidationFailed::fields(['unit_id' => 'required']);
        }
        $unit = $this->expenses->unit($publicId) ?? throw ValidationFailed::fields(['unit_id' => 'not_found']);
        if ($unit->archived) {
            throw ValidationFailed::fields(['unit_id' => 'not_allowed']);
        }
        return $unit;
    }

    /**
     * Photos go to the request or the update; the request's renter sees them. A renter may attach only what they
     * uploaded themselves.
     *
     * @param list<string> $photoIds
     */
    private function attach(array $photoIds, string $owner, int $ownerId, MaintenanceRequest $request): void
    {
        foreach ($photoIds as $photoId) {
            $this->documents->attach(
                $photoId,
                $owner,
                $ownerId,
                $request->renterId,
                false,
                self::PHOTO_TYPE,
                $this->isRenter() ? $this->context->userId : null
            );
        }
    }

    private static function renamed(ValidationFailed $failed): ValidationFailed
    {
        /** @var array<string, string> $fields */
        $fields = $failed->details()['fields'] ?? [];
        $renamed = [];
        foreach ($fields as $field => $code) {
            $renamed[$field === 'amount' ? 'cost' : $field] = $code;
        }
        ksort($renamed);
        return ValidationFailed::fields($renamed);
    }

    private function today(): LocalDate
    {
        return $this->clock->today(new DateTimeZone($this->rules->current()->timezone));
    }

    private function isRenter(): bool
    {
        return $this->context->role === 'renter';
    }

    private function renterId(): ?int
    {
        return $this->isRenter() ? $this->context->renterId : null;
    }

    private function actor(): string
    {
        return $this->isRenter() ? 'renter' : 'staff';
    }
}
