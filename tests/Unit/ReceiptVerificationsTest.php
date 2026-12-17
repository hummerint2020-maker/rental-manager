<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Clock\FrozenClock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Entitlements\Entitlements;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Security\FieldCipher;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Application\ReceiptLinks;
use RentalManager\Modules\Billing\Application\ReceiptVerifications;
use RentalManager\Modules\Billing\Application\VerifyReceipt;
use RentalManager\Modules\Billing\Domain\Receipt;
use RentalManager\Modules\Billing\Domain\ReceiptStatus;
use RentalManager\Modules\Documents\Api\DocumentFile;
use RentalManager\Modules\Documents\Api\GeneratedDocuments;
use RentalManager\Tests\Support\MemoryVerificationStore;

/** Verification tokens (PLAN T12.1): shape, sealing, and the race between two first reads. */
final class ReceiptVerificationsTest extends TestCase
{
    /** @var \ArrayObject<int, string> */
    private \ArrayObject $discarded;

    protected function setUp(): void
    {
        $this->discarded = new \ArrayObject();
    }

    public function testATokenIs128RandomBitsAndIsStoredOnlyHashedAndSealed(): void
    {
        $store = new MemoryVerificationStore();
        $verifications = $this->verifications($store);
        $token = $verifications->token($this->receipt(7));

        self::assertTrue(ReceiptVerifications::wellFormed($token));
        self::assertSame(16, strlen((string) base64_decode(strtr($token, '-_', '+/'), true)));
        self::assertSame([7], array_keys($store->rows));
        self::assertSame(hash('sha256', $token), $store->rows[7]['hash']);
        self::assertSame('sealed[receipts.verify_token|account:3]:' . strrev($token), $store->rows[7]['sealed']);
        self::assertSame($token, $verifications->token($this->receipt(7)), 'A second read returns the same token.');
        self::assertNotSame($token, $verifications->token($this->receipt(8)));
    }

    public function testTheFirstTokenDropsAPdfKeptWithoutAQrCode(): void
    {
        $store = new MemoryVerificationStore();
        $verifications = $this->verifications($store);
        $verifications->token($this->receipt(7));
        $verifications->token($this->receipt(7));
        self::assertSame(['receipt_pdf/receipt/7'], $this->discarded->getArrayCopy(), 'Only the first token drops it.');

        $this->discarded->exchangeArray([]);
        $store = new MemoryVerificationStore();
        $store->racer = 'sealed[receipts.verify_token|account:3]:' . strrev('AAAAAAAAAAAAAAAAAAAAAA');
        $this->verifications($store)->token($this->receipt(9));
        self::assertSame([], $this->discarded->getArrayCopy(), 'The losing request leaves it to the winner.');
    }

    public function testWhenAnotherRequestStoresATokenFirstItsTokenIsUsed(): void
    {
        $store = new MemoryVerificationStore();
        $store->racer = 'sealed[receipts.verify_token|account:3]:' . strrev('AAAAAAAAAAAAAAAAAAAAAA');
        self::assertSame('AAAAAAAAAAAAAAAAAAAAAA', $this->verifications($store)->token($this->receipt(7)));
    }

    public function testTheLinkNeedsTheQrEntitlement(): void
    {
        $store = new MemoryVerificationStore();
        self::assertNull($this->verifications($store, false)->link($this->receipt(7)));
        self::assertSame([], $store->rows, 'No token is made for a link that is not shown.');
        $link = (string) $this->verifications($store, true)->link($this->receipt(7));
        $token = substr($link, -22);
        self::assertSame('https://example.test/app/verify/' . $token, $link);
        self::assertTrue(ReceiptVerifications::wellFormed($token));
    }

    public function testMalformedTokensAreRecognised(): void
    {
        foreach (['', 'short', str_repeat('a', 23), str_repeat('a', 21) . '/', str_repeat('a', 21) . '='] as $bad) {
            self::assertFalse(ReceiptVerifications::wellFormed($bad), $bad);
        }
    }

    public function testThePublicCheckMasksTheRentersName(): void
    {
        self::assertSame('منى ع. ح.', VerifyReceipt::mask('منى علي حسن'));
        self::assertSame('Sara K.', VerifyReceipt::mask("  Sara\t Khaled "));
        self::assertSame('منى', VerifyReceipt::mask('منى'));
        self::assertSame('', VerifyReceipt::mask('   '));
    }

    private function verifications(MemoryVerificationStore $store, bool $qr = true): ReceiptVerifications
    {
        $cipher = new class implements FieldCipher {
            public function encrypt(string $plain, string $context): string
            {
                return 'sealed[' . $context . ']:' . strrev($plain);
            }

            public function decrypt(string $sealed, string $context): string
            {
                $prefix = 'sealed[' . $context . ']:';
                if (!str_starts_with($sealed, $prefix)) {
                    throw new \RuntimeException('Wrong context.');
                }
                return strrev(substr($sealed, strlen($prefix)));
            }
        };
        $links = new class implements ReceiptLinks {
            public function verification(string $token): string
            {
                return 'https://example.test/app/verify/' . $token;
            }
        };
        $entitlements = new class ($qr) implements Entitlements {
            public function __construct(private readonly bool $qr)
            {
            }

            public function limit(string $key): int
            {
                return 0;
            }

            public function enabled(string $key): bool
            {
                return $key === Entitlements::RECEIPTS_QR && $this->qr;
            }
        };
        $documents = new class ($this->discarded) implements GeneratedDocuments {
            /** @param \ArrayObject<int, string> $discarded */
            public function __construct(private readonly \ArrayObject $discarded)
            {
            }

            public function find(string $type, string $ownerType, int $ownerId): ?DocumentFile
            {
                return null;
            }

            public function store(
                string $type,
                string $contents,
                string $name,
                string $ownerType,
                int $ownerId,
                ?int $renterId
            ): DocumentFile {
                throw new \LogicException('Not used.');
            }

            public function discard(string $type, string $ownerType, int $ownerId): void
            {
                $this->discarded->append($type . '/' . $ownerType . '/' . $ownerId);
            }
        };
        return new ReceiptVerifications(
            $store,
            $cipher,
            $links,
            $entitlements,
            new AccountContext(3, 1, 1, 'owner', 'user'),
            new FrozenClock(new DateTimeImmutable('2026-12-17T10:00:00Z')),
            $documents,
            new class implements UnitOfWork {
                public function run(callable $work): mixed
                {
                    return $work();
                }

                public function recordEvent(object $event): void
                {
                }

                public function recordAudit(array $entry): void
                {
                }
            }
        );
    }

    private function receipt(int $id): Receipt
    {
        return new Receipt(
            $id,
            'R' . $id,
            $id,
            1,
            'RCPT-2026-00000' . $id,
            ReceiptStatus::Issued,
            new LocalDate('2026-12-01'),
            new Money(1000, 'EGP'),
            [],
            new DateTimeImmutable('2026-12-01T10:00:00Z')
        );
    }
}
