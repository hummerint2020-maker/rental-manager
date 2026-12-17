<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support;

use DateTimeImmutable;
use RentalManager\Modules\Billing\Application\ReceiptVerificationStore;

/** Verification tokens in memory; `racer`, when set, is the sealed token another request stores first. */
final class MemoryVerificationStore implements ReceiptVerificationStore
{
    /** @var array<int, array{hash: string, sealed: string}> */
    public array $rows = [];
    public ?string $racer = null;

    public function sealed(int $receiptId): ?string
    {
        return $this->rows[$receiptId]['sealed'] ?? null;
    }

    public function add(int $receiptId, string $tokenHash, string $tokenSealed, DateTimeImmutable $now): bool
    {
        if ($this->racer !== null) {
            $this->rows[$receiptId] = ['hash' => 'other', 'sealed' => $this->racer];
            return false;
        }
        $this->rows[$receiptId] = ['hash' => $tokenHash, 'sealed' => $tokenSealed];
        return true;
    }
}
