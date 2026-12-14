<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Modules\Units\Domain\Unit;
use RentalManager\Modules\Units\Domain\UnitDetails;

/** POST /units: checks `units.max` under the account lock, then adds the unit (DOMAIN §5). */
final class CreateUnit
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly UnitStore $units,
        private readonly UnitQuota $quota,
        private readonly Clock $clock
    ) {
    }

    /** @param array{name: string, type: string, availability_flag: string, address: ?string, notes: ?string} $values */
    public function __invoke(array $values): Unit
    {
        $details = UnitInput::details($values);
        $errors = $details->errors();
        if ($errors !== []) {
            throw ValidationFailed::fields($errors);
        }
        return $this->work->run(function () use ($details): Unit {
            $this->quota->reserve();
            $unit = $this->units->add($details, $this->clock->now());
            $after = ['public_id' => $unit->publicId] + $details->toArray();
            $this->audit->record('unit.created', 'unit', $unit->id, [], $after);
            return $unit;
        });
    }
}
