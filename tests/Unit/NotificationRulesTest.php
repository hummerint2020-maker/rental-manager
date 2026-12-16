<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use ArrayObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Clock\FrozenClock;
use RentalManager\Kernel\Money\RoundingMode;
use RentalManager\Modules\Identity\Api\Recipients;
use RentalManager\Modules\Notifications\Application\NotificationListener;
use RentalManager\Modules\Notifications\Application\NotificationStore;
use RentalManager\Modules\Notifications\Domain\Notification;
use RentalManager\Modules\Settings\Api\AccountRules;
use RentalManager\Modules\Settings\Api\AccountRuleSet;

/** Which members an outbox event notifies, with which dedupe key and display data (PLAN T8.1, DOMAIN §19). */
final class NotificationRulesTest extends TestCase
{
    /** @var ArrayObject<int, array{int, string, string, string, string, array<string, mixed>}> */
    private ArrayObject $added;

    protected function setUp(): void
    {
        $this->added = new ArrayObject();
    }

    public function testADecisionReachesTheRenterLoginsOnTheAccountLocalDay(): void
    {
        $this->listener()->handle('E1', 'submission.rejected', [
            'submission_id' => 'SUB1', 'renter_id' => 'R1', 'renter_ref' => 7, 'reason_code' => 'unclear_proof',
            'payment_id' => 'P1', 'actor_user_id' => 10,
        ]);
        self::assertSame([
            [70, 'submission_rejected', 'payment_submission', 'SUB1', 'submission_rejected:SUB1:2026-12-17',
                ['reason_code' => 'unclear_proof']],
            [71, 'submission_rejected', 'payment_submission', 'SUB1', 'submission_rejected:SUB1:2026-12-17',
                ['reason_code' => 'unclear_proof']],
        ], $this->added->getArrayCopy());
    }

    public function testStaffHearOfReportsExceptTheOneWhoActed(): void
    {
        $this->listener()->handle('E2', 'submission.created', [
            'submission_id' => 'SUB2', 'renter_id' => 'R1', 'amount' => 500000, 'currency' => 'EGP',
            'actor_user_id' => 70,
        ]);
        self::assertSame([10, 11], array_column($this->added->getArrayCopy(), 0));
        self::assertSame(['amount' => 500000, 'currency' => 'EGP'], $this->added[0][5]);

        $this->added->exchangeArray([]);
        $this->listener()->handle('E3', 'maintenance.updated', [
            'request_id' => 'M1', 'status' => 'assigned', 'renter_ref' => 7, 'title' => 'Tap', 'actor_user_id' => 11,
        ]);
        self::assertSame([10, 70, 71], array_column($this->added->getArrayCopy(), 0));
    }

    public function testUnknownEventsAndEventsWithoutTheirEntityAreIgnored(): void
    {
        $this->listener()->handle('E4', 'expense.created', ['expense_id' => 'X1']);
        $this->listener()->handle('E5', 'submission.approved', ['renter_ref' => 7]);
        $this->listener()->handle('E6', 'deposit.settled', ['settlement_id' => 'S1']);
        self::assertSame([], $this->added->getArrayCopy());
    }

    private function listener(): NotificationListener
    {
        $store = new class ($this->added) implements NotificationStore {
            /** @param ArrayObject<int, array{int, string, string, string, string, array<string, mixed>}> $added */
            public function __construct(private readonly ArrayObject $added)
            {
            }

            public function add(
                int $userId,
                string $type,
                string $entityType,
                string $entityId,
                string $dedupeKey,
                array $data,
                DateTimeImmutable $now
            ): bool {
                $this->added->append([$userId, $type, $entityType, $entityId, $dedupeKey, $data]);
                return true;
            }

            public function page(int $userId, bool $unreadOnly, int $offset, int $limit): array
            {
                return [[], 0];
            }

            public function unread(int $userId): int
            {
                return 0;
            }

            public function find(int $userId, string $publicId): ?Notification
            {
                return null;
            }

            public function markRead(int $userId, int $id, DateTimeImmutable $now): void
            {
            }

            public function markAllRead(int $userId, DateTimeImmutable $now): int
            {
                return 0;
            }

            public function emailChoices(int $userId): array
            {
                return [];
            }

            public function saveEmailChoices(int $userId, array $choices, DateTimeImmutable $now): void
            {
            }
        };
        $recipients = new class implements Recipients {
            public function staff(): array
            {
                return [10, 11];
            }

            public function renterUsers(int $renterId): array
            {
                return $renterId === 7 ? [70, 71] : [];
            }
        };
        $rules = new class implements AccountRules {
            public function current(): AccountRuleSet
            {
                return new AccountRuleSet('Africa/Cairo', 'EGP', RoundingMode::HalfUp, 100, 0);
            }
        };
        // 23:30 UTC on the 16th is already the 17th in Cairo.
        $clock = new FrozenClock(new DateTimeImmutable('2026-12-16T23:30:00Z'));
        return new NotificationListener($store, $recipients, $rules, $clock);
    }
}
