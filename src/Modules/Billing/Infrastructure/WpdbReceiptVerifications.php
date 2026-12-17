<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Application\ReceiptVerificationStore;

final class WpdbReceiptVerifications extends TenantRepository implements ReceiptVerificationStore
{
    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table
    ) {
        parent::__construct($db, $context);
    }

    public function sealed(int $receiptId): ?string
    {
        $rows = $this->select($this->table, ['receipt_id' => $receiptId]);
        return $rows === [] ? null : (string) $rows[0]['token_sealed'];
    }

    public function add(int $receiptId, string $tokenHash, string $tokenSealed, DateTimeImmutable $now): bool
    {
        // INSERT IGNORE: a second request racing to give the same receipt a token loses quietly on receipt_identity.
        $inserted = $this->db->execute(
            'INSERT IGNORE INTO %i (account_id, receipt_id, token_hash, token_sealed, created_at) '
            . 'VALUES (%d, %d, %s, %s, %s)',
            $this->table,
            $this->context->accountId,
            $receiptId,
            $tokenHash,
            $tokenSealed,
            $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')
        );
        return $inserted === 1;
    }
}
