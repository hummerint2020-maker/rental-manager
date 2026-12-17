<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Kernel\Errors\NotFound;

/**
 * GET /public/receipts/verify (PLAN T12.2): anyone holding a receipt's link can check that the receipt is real and
 * whether it still stands. It shows only what is printed on the receipt itself, with the renter's name masked, and
 * nothing that identifies a record (no ids, contract or unit). Unknown and malformed tokens get the same 404.
 */
final class VerifyReceipt
{
    public function __construct(private readonly ReceiptVerificationLookup $lookup)
    {
    }

    /** @return array<string, mixed> */
    public function __invoke(string $token): array
    {
        $found = ReceiptVerifications::wellFormed($token)
            ? $this->lookup->byTokenHash(ReceiptVerifications::hash($token))
            : null;
        if ($found === null) {
            throw new NotFound('not_found', 'Receipt not found.');
        }
        $snapshot = $found->snapshot;
        $issuer = is_array($snapshot['issuer'] ?? null) ? $snapshot['issuer'] : [];
        $renter = is_array($snapshot['renter'] ?? null) ? $snapshot['renter'] : [];
        return [
            'number' => $found->number,
            'status' => $found->status,
            'issuer' => is_string($issuer['name'] ?? null) ? $issuer['name'] : null,
            'locale' => ($issuer['locale'] ?? 'ar') === 'en' ? 'en' : 'ar',
            'renter' => self::mask(is_string($renter['name'] ?? null) ? $renter['name'] : ''),
            'issued_on' => is_string($snapshot['issued_on'] ?? null) ? $snapshot['issued_on'] : null,
            'received_on' => $found->receivedOn,
            'amount' => ['amount' => $found->amount, 'currency' => $found->currency],
            'voided_at' => $found->voidedAt,
            'replaced_by' => $found->replacedBy,
        ];
    }

    /** "منى علي حسن" becomes "منى ع. ح.": the first word whole, then the first letter of each other word. */
    public static function mask(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
        if ($words === false || $words === []) {
            return '';
        }
        $masked = [array_shift($words)];
        foreach ($words as $word) {
            $masked[] = mb_substr($word, 0, 1) . '.';
        }
        return implode(' ', $masked);
    }
}
