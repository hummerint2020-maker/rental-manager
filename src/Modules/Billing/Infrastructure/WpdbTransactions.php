<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Application\TransactionStore;
use RentalManager\Modules\Billing\Domain\TransactionDraft;

final class WpdbTransactions extends TenantRepository implements TransactionStore
{
    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $transactions,
        private readonly string $allocations,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function post(TransactionDraft $draft, ?int $createdBy, DateTimeImmutable $now): int
    {
        $stamp = self::time($now);
        $publicId = $this->ids->generate();
        $this->insert($this->transactions, [
            'public_id' => $publicId,
            'renter_id' => $draft->renterId,
            'contract_id' => $draft->contractId,
            'direction' => $draft->direction->value,
            'kind' => $draft->kind->value,
            'status' => 'posted',
            'amount' => $draft->amount->amount,
            'currency' => $draft->amount->currency,
            'received_on' => $draft->receivedOn->value,
            'created_by' => $createdBy,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
        return (int) $this->db->fetchValue(
            'SELECT id FROM %i WHERE account_id = %d AND public_id = %s',
            $this->transactions,
            $this->context->accountId,
            $publicId
        );
    }

    public function allocate(
        int $transactionId,
        int $chargeId,
        Money $amount,
        ?int $createdBy,
        DateTimeImmutable $now
    ): void {
        $stamp = self::time($now);
        $this->insert($this->allocations, [
            'transaction_id' => $transactionId,
            'charge_id' => $chargeId,
            'amount' => $amount->amount,
            'currency' => $amount->currency,
            'created_by' => $createdBy,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
    }

    private static function time(DateTimeImmutable $now): string
    {
        return $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
