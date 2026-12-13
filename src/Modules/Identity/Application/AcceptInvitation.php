<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Modules\Identity\Domain\InvitationToken;
use RentalManager\Modules\Identity\Domain\LoginIdentifier;
use RentalManager\Modules\Identity\Domain\MembershipKey;

/**
 * Accepts an invitation by token. A signed-in user joins with their own account. A guest gets a new user with
 * the password they choose, unless the invitation's email or mobile already belongs to a user: then they must
 * sign in first, so a token can never set the password of an existing account.
 * Every unusable token (unknown, used, revoked, expired) gets the same 404 invitation_invalid.
 */
final class AcceptInvitation
{
    public const MIN_PASSWORD = 8;

    public function __construct(
        private readonly InvitationLookup $lookup,
        private readonly UserAccounts $users,
        private readonly LoginIdentifiers $identifiers,
        private readonly InvitationCompletion $completion,
        private readonly Clock $clock
    ) {
    }

    public function __invoke(int $userId, string $token, string $password, string $displayName): MembershipKey
    {
        $invalid = new NotFound('invitation_invalid', 'The invitation is unknown, used, revoked or expired.');
        if (!InvitationToken::isWellFormed($token)) {
            throw $invalid;
        }
        $hash = InvitationToken::hash($token);
        $invitation = $this->lookup->byTokenHash($hash);
        if ($invitation === null || !$invitation->isUsable($this->clock->now())) {
            throw $invalid;
        }
        if ($userId < 1) {
            $userId = $this->newUser($invitation->email, $invitation->mobile, $password, $displayName);
        }
        return $this->completion->complete($invitation->accountId, $hash, $userId);
    }

    private function newUser(?string $email, ?string $mobile, string $password, string $displayName): int
    {
        $taken = ($email !== null && ($this->users->idByEmail($email) !== null
                || $this->identifiers->userFor($email) !== null))
            || ($mobile !== null && $this->identifiers->userFor($mobile) !== null);
        if ($taken) {
            throw new Conflict('sign_in_required', 'This contact already has an account; sign in to accept.');
        }
        $displayName = trim($displayName);
        $errors = [];
        if (mb_strlen($password, 'UTF-8') < self::MIN_PASSWORD || strlen($password) > 200) {
            $errors['password'] = 'too_short';
        }
        if ($displayName === '' || mb_strlen($displayName, 'UTF-8') > 190) {
            $errors['display_name'] = 'required';
        }
        if ($errors !== []) {
            throw ValidationFailed::fields($errors);
        }
        $userId = $this->users->create($email, $displayName, $password);
        $now = $this->clock->now();
        if ($email !== null) {
            $this->identifiers->add($userId, LoginIdentifier::EMAIL, $email, $now);
        }
        if ($mobile !== null) {
            $this->identifiers->add($userId, LoginIdentifier::MOBILE, $mobile, $now);
        }
        return $userId;
    }
}
