<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use LogicException;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Entitlements\Entitlements;
use RentalManager\Kernel\Security\FieldCipher;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Domain\Receipt;
use RentalManager\Modules\Documents\Api\GeneratedDocuments;

/**
 * The verification token of a receipt (PLAN T12.1): 128 random bits, URL-safe. A receipt gets its token the first
 * time it is read or printed, so receipts issued before this feature get one too. Only the SHA-256 hash (for the
 * public lookup) and the sealed token (to print the same link again) are stored. Voiding keeps the token, so a
 * printed QR code then shows the receipt as voided.
 */
final class ReceiptVerifications
{
    private const TOKEN_BYTES = 16;

    public function __construct(
        private readonly ReceiptVerificationStore $store,
        private readonly FieldCipher $cipher,
        private readonly ReceiptLinks $links,
        private readonly Entitlements $entitlements,
        private readonly AccountContext $context,
        private readonly Clock $clock,
        private readonly GeneratedDocuments $documents,
        private readonly UnitOfWork $work
    ) {
    }

    /** The public verification link, or null when the account's plan does not include `receipts.qr`. */
    public function link(Receipt $receipt): ?string
    {
        if (!$this->entitlements->enabled(Entitlements::RECEIPTS_QR)) {
            return null;
        }
        return $this->links->verification($this->token($receipt));
    }

    /** The receipt's token, made and stored the first time it is asked for. */
    public function token(Receipt $receipt): string
    {
        $sealed = $this->store->sealed($receipt->id);
        if ($sealed !== null) {
            return $this->cipher->decrypt($sealed, self::scopeFor($this->context->accountId));
        }
        $token = rtrim(strtr(base64_encode(random_bytes(self::TOKEN_BYTES)), '+/', '-_'), '=');
        $sealed = $this->cipher->encrypt($token, self::scopeFor($this->context->accountId));
        $added = $this->work->run(function () use ($receipt, $token, $sealed): bool {
            if (!$this->store->add($receipt->id, self::hash($token), $sealed, $this->clock->now())) {
                return false;
            }
            // A PDF kept from before the receipt had a token has no QR code: drop it so the next one prints it.
            $this->documents->discard(ReceiptPdfs::DOCUMENT_TYPE, ReceiptPdfs::OWNER_TYPE, $receipt->id);
            return true;
        });
        if ($added) {
            return $token;
        }
        // Another request gave this receipt its token between the read and the insert: use that one.
        $sealed = $this->store->sealed($receipt->id)
            ?? throw new LogicException('Receipt ' . $receipt->id . ' has no verification token after a conflict.');
        return $this->cipher->decrypt($sealed, self::scopeFor($this->context->accountId));
    }

    /** What the public lookup searches: tokens are never stored or compared in the clear. */
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Whether a string has the shape of a token, so malformed input never reaches the database. */
    public static function wellFormed(string $token): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{22}$/', $token) === 1;
    }

    /** The context a sealed token of this account is bound to. */
    public static function scopeFor(int $accountId): string
    {
        return 'receipts.verify_token|account:' . $accountId;
    }
}
