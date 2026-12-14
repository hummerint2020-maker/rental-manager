<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Modules\Renters\Domain\IdNumber;

/**
 * PATCH /renters/{id}: changes the given fields; `id_number` replaces or (null) clears the sealed number.
 * Only what changed is audited, and the id number only by its last four characters.
 */
final class UpdateRenter
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly RenterStore $renters,
        private readonly RenterAccess $access,
        private readonly RenterSecrets $secrets,
        private readonly Clock $clock
    ) {
    }

    /**
     * @param array<string, mixed> $changes a subset of the RenterDetails fields
     * @param bool $idGiven whether the request had an id_number key ($idNumber null or '' clears it)
     * @return array<string, mixed>
     */
    public function __invoke(string $publicId, array $changes, bool $idGiven, ?string $idNumber): array
    {
        return $this->work->run(function () use ($publicId, $changes, $idGiven, $idNumber): array {
            $renter = $this->access->load($publicId, true);
            $before = $renter->details->toArray();
            /** @var array{party_type: string, full_name: string, mobile: ?string, email: ?string, employer: ?string, emergency_contact: ?array{name: ?string, mobile: ?string, relation: ?string}} $merged */
            $merged = array_intersect_key($changes, $before) + $before;
            $details = RenterInput::details($merged);
            $errors = array_filter(
                $details->errors(),
                static fn (string $field): bool => array_key_exists(explode('.', $field)[0], $changes),
                ARRAY_FILTER_USE_KEY
            );
            $number = null;
            $clear = $idGiven && ($idNumber === null || trim($idNumber) === '');
            if ($idGiven && !$clear) {
                $number = IdNumber::parse((string) $idNumber);
                if ($number === null) {
                    $errors['id_number'] = 'invalid';
                }
            }
            if ($errors !== []) {
                throw ValidationFailed::fields($errors);
            }
            $now = $this->clock->now();
            $auditBefore = [];
            $auditAfter = [];
            if ($details->toArray() !== $before) {
                $this->renters->change($renter, $details, $now);
                $auditBefore = $before;
                $auditAfter = $details->toArray();
            }
            $sameNumber = $number !== null && $this->secrets->open($renter) === $number->value;
            if (($clear && $renter->idNumberSealed !== null) || ($number !== null && !$sameNumber)) {
                [$sealed, $last4] = $number === null ? [null, null] : $this->secrets->seal($number);
                $this->renters->setIdNumber($renter, $sealed, $last4, $now);
                $auditBefore['id_number_last4'] = $renter->idNumberLast4;
                $auditAfter['id_number_last4'] = $last4;
                $auditAfter['id_number_changed'] = true;
            }
            if ($auditAfter !== []) {
                $this->audit->record('renter.updated', 'renter', $renter->id, $auditBefore, $auditAfter);
            }
            return $this->access->view($this->access->load($publicId));
        });
    }
}
