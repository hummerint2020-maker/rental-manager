<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Receipt;
use RentalManager\Modules\Billing\Domain\ReceiptFilter;

/** Port: receipts of the context account (DOMAIN §11). */
interface ReceiptStore
{
    /** @param array<string, mixed> $snapshot */
    public function add(
        int $transactionId,
        int $renterId,
        string $number,
        LocalDate $receivedOn,
        Money $amount,
        array $snapshot,
        DateTimeImmutable $issuedAt,
        ?int $replacesReceiptId
    ): Receipt;

    public function find(string $publicId, bool $forUpdate = false): ?Receipt;

    /** The receipt issued in place of a voided one, if any. */
    public function replacing(int $receiptId): ?Receipt;

    public function byTransaction(int $transactionId, bool $forUpdate = false): ?Receipt;

    /**
     * @param list<int> $transactionIds
     * @return array<int, Receipt> by transaction id
     */
    public function byTransactions(array $transactionIds): array;

    /**
     * Newest first: by received date, then by id.
     *
     * @return array{0: list<Receipt>, 1: int} the page and the total
     */
    public function search(ReceiptFilter $filter, int $offset, int $limit): array;

    /** Stores what voiding changed. */
    public function save(Receipt $receipt, DateTimeImmutable $now): void;
}
