<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\NotFound;

/**
 * POST /renters/{id}/reveal-id: returns the full id number and records who saw it. The audit entry names the
 * renter and the last four only, never the number.
 */
final class RevealRenterId
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly RenterAccess $access,
        private readonly RenterSecrets $secrets
    ) {
    }

    public function __invoke(string $publicId): string
    {
        return $this->work->run(function () use ($publicId): string {
            $renter = $this->access->load($publicId);
            $number = $this->secrets->open($renter);
            if ($number === null) {
                throw new NotFound('not_found', 'No id number is on file for this renter.');
            }
            $this->audit->record('renter.id_revealed', 'renter', $renter->id, [], [], [
                'id_number_last4' => $renter->idNumberLast4,
            ]);
            return $number;
        });
    }
}
