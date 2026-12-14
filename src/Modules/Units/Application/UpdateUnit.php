<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Modules\Units\Domain\UnitDetails;

/** PATCH /units/{id}: changes the given fields; audits only what changed. */
final class UpdateUnit
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly UnitStore $units,
        private readonly UnitAccess $access,
        private readonly Clock $clock
    ) {
    }

    /**
     * @param array<string, string|null> $changes a subset of name, type, availability_flag, address, notes
     * @return array<string, mixed>
     */
    public function __invoke(string $publicId, array $changes): array
    {
        return $this->work->run(function () use ($publicId, $changes): array {
            $unit = $this->access->load($publicId, true);
            $before = $unit->details->toArray();
            /** @var array{name: string, type: string, availability_flag: string, address: ?string, notes: ?string} $merged */
            $merged = array_intersect_key($changes, $before) + $before;
            $details = UnitInput::details($merged);
            $errors = array_intersect_key($details->errors(), $changes);
            if ($errors !== []) {
                throw ValidationFailed::fields($errors);
            }
            if ($details->toArray() !== $before) {
                $this->units->change($unit, $details, $this->clock->now());
                $this->audit->record('unit.updated', 'unit', $unit->id, $before, $details->toArray());
            }
            return $this->access->view($this->access->load($publicId));
        });
    }
}
