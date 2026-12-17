<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Application;

use RentalManager\Kernel\Security\FieldCipher;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Renters\Domain\IdNumber;
use RentalManager\Modules\Renters\Domain\Renter;

/** Seals and opens renter id numbers; the context binds each sealed value to this field and this account. */
final class RenterSecrets
{
    public function __construct(private readonly FieldCipher $cipher, private readonly AccountContext $context)
    {
    }

    /** @return array{0: string, 1: string} sealed value and last four */
    public function seal(IdNumber $number): array
    {
        return [$this->cipher->encrypt($number->value, $this->scope()), $number->last4()];
    }

    public function open(Renter $renter): ?string
    {
        $sealed = $renter->idNumberSealed;
        return $sealed === null ? null : $this->cipher->decrypt($sealed, $this->scope());
    }

    /** The context a sealed id number of this account is bound to; the restore check opens values with it too. */
    public static function scopeFor(int $accountId): string
    {
        return 'renters.id_number|account:' . $accountId;
    }

    private function scope(): string
    {
        return self::scopeFor($this->context->accountId);
    }
}
