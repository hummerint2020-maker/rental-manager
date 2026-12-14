<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Api;

/** How the current account names itself on documents such as receipts (DOMAIN §11, §20). */
interface DocumentIssuer
{
    /** The receipt number prefix, for example "RCPT-". */
    public function receiptPrefix(): string;

    /** The name printed on documents; null when the owner left it empty. */
    public function displayName(): ?string;

    /** The account's document language, "ar" or "en". */
    public function locale(): string;
}
