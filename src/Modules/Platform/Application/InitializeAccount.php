<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\MembershipRef;
use RentalManager\Modules\Identity\Api\Memberships;
use RentalManager\Modules\Settings\Api\AccountSettingsInitializer;

/**
 * Second step of account creation, in the new account's scope: settings, owner membership, a trial subscription,
 * activation and audit commit together, so an account is active only when it has all of them.
 */
final class InitializeAccount
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly AccountSettingsInitializer $settings,
        private readonly Memberships $memberships,
        private readonly AccountActivation $activation,
        private readonly SubscriptionStart $subscriptions,
        private readonly AccountContext $context
    ) {
    }

    public function __invoke(string $name, string $publicId, int $ownerUserId): MembershipRef
    {
        return $this->work->run(function () use ($name, $publicId, $ownerUserId): MembershipRef {
            $this->settings->initializeDefaults($name);
            $owner = $this->memberships->addOwner($ownerUserId);
            $subscription = $this->subscriptions->startTrial();
            $this->activation->activate();
            $this->audit->record(
                'account.created',
                'account',
                $this->context->accountId,
                [],
                ['public_id' => $publicId, 'name' => $name, 'admin_status' => 'active'],
                ['owner_user_id' => $ownerUserId]
            );
            $this->audit->record(
                'membership.created',
                'membership',
                $owner->id,
                [],
                ['public_id' => $owner->publicId, 'user_id' => $ownerUserId, 'role' => 'owner', 'status' => 'active']
            );
            $this->audit->record(
                'subscription.started',
                'account',
                $this->context->accountId,
                [],
                $subscription
            );
            return $owner;
        });
    }
}
