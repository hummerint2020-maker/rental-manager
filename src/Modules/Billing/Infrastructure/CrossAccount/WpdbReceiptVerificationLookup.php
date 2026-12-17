<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure\CrossAccount;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Tenancy\CrossAccount;
use RentalManager\Modules\Billing\Application\ReceiptVerificationLookup;
use RentalManager\Modules\Billing\Domain\VerifiedReceipt;

/**
 * The public receipt check (PLAN T12.2) runs before any account is known, so it reads across accounts. It accepts
 * only a token hash, and every join keeps to the account of the matched token.
 */
final class WpdbReceiptVerificationLookup implements ReceiptVerificationLookup, CrossAccount
{
    public function __construct(
        private readonly Connection $db,
        private readonly string $verifications,
        private readonly string $receipts
    ) {
    }

    public function byTokenHash(string $tokenHash): ?VerifiedReceipt
    {
        $row = $this->db->fetchRow(
            'SELECT r.receipt_number, r.status, r.received_on, r.amount, r.currency, r.snapshot, r.voided_at,'
                . ' n.receipt_number AS replaced_by'
                . ' FROM %i v'
                . ' JOIN %i r ON r.id = v.receipt_id AND r.account_id = v.account_id'
                . ' LEFT JOIN %i n ON n.replaces_receipt_id = r.id AND n.account_id = r.account_id'
                . ' WHERE v.token_hash = %s',
            $this->verifications,
            $this->receipts,
            $this->receipts,
            $tokenHash
        );
        if ($row === null) {
            return null;
        }
        $snapshot = json_decode((string) $row['snapshot'], true);
        $voidedAt = $row['voided_at'] === null ? null
            : (new DateTimeImmutable((string) $row['voided_at'], new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        return new VerifiedReceipt(
            (string) $row['receipt_number'],
            (string) $row['status'],
            (string) $row['received_on'],
            (int) $row['amount'],
            (string) $row['currency'],
            is_array($snapshot) ? $snapshot : [],
            $voidedAt,
            $row['replaced_by'] === null ? null : (string) $row['replaced_by']
        );
    }
}
