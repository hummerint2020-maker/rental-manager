<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use LogicException;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Domain\SupportGrant;

/** A System Admin asks the account owner for support access (DOMAIN §17). Runs in the account's scope. */
final class RequestSupport
{
    public function __construct(
        private readonly SupportGrantStore $grants,
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly AccountContext $context,
        private readonly Clock $clock
    ) {
    }

    public function __invoke(string $scope, int $hours, string $reason): SupportGrant
    {
        if ($this->context->actorType !== 'system_admin' || $this->context->userId === null) {
            throw new LogicException('Only a System Admin requests support access.');
        }
        $errors = SupportGrant::check($scope, $hours, $reason);
        if ($errors !== []) {
            throw ValidationFailed::fields($errors);
        }
        $admin = $this->context->userId;
        return $this->work->run(function () use ($admin, $scope, $hours, $reason): SupportGrant {
            $grant = $this->grants->add($admin, $scope, $hours, trim($reason), $this->clock->now());
            $this->audit->record(
                'support.requested',
                'support_grant',
                $grant->id,
                [],
                ['scope' => $scope, 'hours' => $hours, 'status' => 'pending'],
                ['reason' => trim($reason)]
            );
            return $grant;
        });
    }
}
