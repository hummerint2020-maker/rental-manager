<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use RentalManager\Kernel\Entitlements\AccountStanding;
use RentalManager\Kernel\Errors\Unauthenticated;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Modules\Identity\Api\Authorizer;
use RentalManager\Modules\Settings\Api\AccountLocales;

/**
 * GET /me: the signed-in user, their memberships, and the current account's permissions, locale, currency and
 * access mode with its banner (DOMAIN §3) when one is chosen.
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
        foreach ($this->resolver->memberships($userId) as $membership) {
            $account = $this->accounts->find($membership->accountId);
            if ($account === null) {
                continue;
            }
            $memberships[$account->id] = [
                'id' => $membership->publicId,
                'role' => $membership->role,
                'account' => ['id' => $account->publicId, 'name' => $account->name],
            ];
        }
        $current = null;
        $chosen = $accountPublicId !== null && $accountPublicId !== '';
        if ($chosen || $memberships !== []) {
            try {
                $context = $this->resolver->context($userId, $accountPublicId);
                $current = [
                    'account_id' => $memberships[$context->accountId]['account']['id'] ?? null,
                    'role' => $context->role,
                    'permissions' => $this->authorizer->permissions($context),
                    'locale' => $this->locales->locale($context->accountId),
                    'currency' => $this->locales->currency($context->accountId),
                    'access' => $this->access($context->accountId),
                ];
            } catch (ValidationFailed) {
                // Several memberships and no header: the app shows the account switcher.
            }
        }
        return [
            'user' => ['display_name' => $profile->displayName, 'email' => $profile->email],
            'memberships' => array_values($memberships),
            'current' => $current,
        ];
    }

    /** @return array{mode: string, banner: ?array{kind: string, ends_at: ?string, message: string}} */
    private function access(int $accountId): array
    {
        $standing = $this->standing->of($accountId);
        return ['mode' => $standing['mode'], 'banner' => $standing['banner']];
    }
}
