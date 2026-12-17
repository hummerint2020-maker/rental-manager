<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use LogicException;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Domain\SupportGrant;

/**
 * The owner's answer to support access (DOMAIN §17): approve or reject a pending request, revoke a pending or
 * active grant. An approved grant runs for its hours from approval.
 */
final class DecideSupport
{
    public function __construct(
        private readonly SupportGrantStore $grants,
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly AccountContext $context,
        private readonly Clock $clock
    ) {
    }

    public function approve(string $publicId): SupportGrant
    {
        return $this->decide($publicId, ['pending'], 'support.approved', function (SupportGrant $grant): void {
            $now = $this->clock->now();
            $this->grants->approve($grant->id, $this->user(), $now, $now->modify('+' . $grant->hours . ' hours'));
        });
    }

    public function reject(string $publicId): SupportGrant
    {
        return $this->decide($publicId, ['pending'], 'support.rejected', function (SupportGrant $grant): void {
            $this->grants->reject($grant->id, $this->user(), $this->clock->now());
        });
    }

    public function revoke(string $publicId): SupportGrant
    {
        return $this->decide($publicId, ['pending', 'active'], 'support.revoked', function (SupportGrant $grant): void {
            $this->grants->revoke($grant->id, $this->user(), $this->clock->now());
        });
    }

    /**
     * @param list<string> $states
     * @param \Closure(SupportGrant): void $change
     */
    private function decide(string $publicId, array $states, string $action, \Closure $change): SupportGrant
    {
        return $this->work->run(function () use ($publicId, $states, $action, $change): SupportGrant {
            $grant = $this->grants->lock($publicId) ?? throw new NotFound('not_found', 'Unknown support grant.');
            $state = $grant->state($this->clock->now());
            if (!in_array($state, $states, true)) {
                throw new Conflict('support_grant_closed', 'The support grant is ' . $state . '.');
            }
            $change($grant);
            $after = $this->grants->lock($publicId) ?? throw new LogicException('The support grant disappeared.');
            $this->audit->record(
                $action,
                'support_grant',
                $grant->id,
                ['state' => $state],
                [
                    'state' => $after->state($this->clock->now()),
                    'expires_at' => $after->expiresAt?->format('Y-m-d H:i:s'),
                ]
            );
            return $after;
        });
    }

    private function user(): int
    {
        return $this->context->userId ?? throw new LogicException('A support decision needs a signed-in user.');
    }
}
