<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use DateTimeInterface;
use RentalManager\Modules\Identity\Domain\Invitation;

/** The public shape of an invitation; the token hash and internal ids never leave the module. */
final class InvitationView
{
    /** @return array<string, mixed> */
    public static function of(Invitation $invitation): array
    {
        return [
            'id' => $invitation->publicId,
            'role' => $invitation->role,
            'email' => $invitation->email,
            'mobile' => $invitation->mobile,
            'status' => $invitation->status,
            'expires_at' => $invitation->expiresAt->format(DateTimeInterface::ATOM),
            'created_at' => $invitation->createdAt->format(DateTimeInterface::ATOM),
        ];
    }
}
