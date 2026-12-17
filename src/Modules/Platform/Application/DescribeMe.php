<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use RentalManager\Kernel\Entitlements\AccountStanding;
use RentalManager\Kernel\Errors\Unauthenticated;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Modules\Identity\Api\ActiveMembership;
use RentalManager\Modules\Identity\Api\ActiveSupport;
use RentalManager\Modules\Identity\Api\Authorizer;
use RentalManager\Modules\Settings\Api\AccountLocales;

/**
 * GET /me: the signed-in user, their memberships, and the current account's permissions, locale, currency and
 * access mode with its banner (DOMAIN §3) when one is chosen. In support mode (DOMAIN §17) `current.support` gives the
 * grant's scope and when it ends.
 */
final class DescribeMe
{
    public function __construct(
        private readonly ResolveAccount $resolver,
        private readonly AccountDirectory $accounts,
        private readonly UserProfiles $users,
        private readonly Authorizer $authorizer,
        private readonly AccountLocales $locales,
        private readonly AccountStanding $standing
    ) {
    }

    /** @return array<string, mixed> */
    public function __invoke(int $userId, ?string $accountPublicId): array
    {
        $profile = $userId > 0 ? $this->users->find($userId) : null;
        if ($profile === null) {
            throw new Unauthenticated('authentication_required', 'Sign in to continue.');
        }
        $memberships = [];
        $own = $this->resolver->memberships($userId);
        $grants = $this->resolver->supportGrants($userId);
        $accounts = $this->accounts->findMany(array_merge(
            array_map(static fn (ActiveMembership $membership): int => $membership->accountId, $own),
            array_map(static fn (ActiveSupport $grant): int => $grant->accountId, $grants)
        ));
        foreach ($own as $membership) {
            $account = $accounts[$membership->accountId] ?? null;
            if ($account === null) {
                continue;
            }
            $memberships[$account->id] = [
                'id' => $membership->publicId,
                'role' => $membership->role,
                'account' => ['id' => $account->publicId, 'name' => $account->name],
            ];
        }
        $member = $memberships !== [];
        // A System Admin's live support grants show as `support` entries, so the app can open the account.
        foreach ($grants as $grant) {
            $account = $accounts[$grant->accountId] ?? null;
            if ($account === null || isset($memberships[$account->id])) {
                continue;
            }
            $memberships[$account->id] = [
                'id' => $grant->grantPublicId,
                'role' => 'support',
                'account' => ['id' => $account->publicId, 'name' => $account->name],
            ];
        }
        $current = null;
        $chosen = $accountPublicId !== null && $accountPublicId !== '';
        if ($chosen || $member) {
            try {
                $context = $this->resolver->context($userId, $accountPublicId);
                $current = [
                    'account_id' => $memberships[$context->accountId]['account']['id'] ?? null,
                    'role' => $context->role,
                    'permissions' => $this->authorizer->permissions($context),
                    'locale' => $this->locales->locale($context->accountId),
                    'currency' => $this->locales->currency($context->accountId),
                    'access' => $this->access($context->accountId),
                    'support' => $context->supportScope === null ? null : [
                        'scope' => $context->supportScope,
                        'expires_at' => $this->supportEnd($userId, $context->accountId),
                    ],
                ];
            } catch (ValidationFailed) {
                // Several memberships and no header: the app shows the account switcher. Support entries always
                // need the header, so an admin with only support grants picks one too.
            }
        }
        return [
            'user' => ['display_name' => $profile->displayName, 'email' => $profile->email],
            'memberships' => array_values($memberships),
            'current' => $current,
        ];
    }

    private function supportEnd(int $userId, int $accountId): ?string
    {
        foreach ($this->resolver->supportGrants($userId) as $grant) {
            if ($grant->accountId === $accountId) {
                return $grant->expiresAt;
            }
        }
        return null;
    }

    /** @return array{mode: string, banner: ?array{kind: string, ends_at: ?string, message: string}} */
    private function access(int $accountId): array
    {
        $standing = $this->standing->of($accountId);
        return ['mode' => $standing['mode'], 'banner' => $standing['banner']];
    }
}
