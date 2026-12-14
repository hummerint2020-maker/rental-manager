<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Modules\Renters\Domain\IdNumber;
use RentalManager\Modules\Renters\Domain\Renter;

/** POST /renters. The id number is sealed before it is stored and never written to the audit log. */
final class CreateRenter
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly RenterStore $renters,
        private readonly RenterSecrets $secrets,
        private readonly Clock $clock
    ) {
    }

    /**
     * @param array{party_type: string, full_name: string, mobile: ?string, email: ?string, employer: ?string,
     *     emergency_contact: ?array{name: ?string, mobile: ?string, relation: ?string}} $values
     */
    public function __invoke(array $values, ?string $idNumber): Renter
    {
        $details = RenterInput::details($values);
        $errors = $details->errors();
        $number = null;
        if ($idNumber !== null && trim($idNumber) !== '') {
            $number = IdNumber::parse($idNumber);
            if ($number === null) {
                $errors['id_number'] = 'invalid';
            }
        }
        if ($errors !== []) {
            throw ValidationFailed::fields($errors);
        }
        [$sealed, $last4] = $number === null ? [null, null] : $this->secrets->seal($number);
        return $this->work->run(function () use ($details, $sealed, $last4): Renter {
            $renter = $this->renters->add($details, $sealed, $last4, $this->clock->now());
            $this->audit->record('renter.created', 'renter', $renter->id, [], ['public_id' => $renter->publicId]
                + $details->toArray() + ['id_number_last4' => $last4]);
            return $renter;
        });
    }
}
