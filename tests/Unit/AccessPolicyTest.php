<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RentalManager\Modules\Platform\Domain\AccessPolicy;

final class AccessPolicyTest extends TestCase
{
    private const NOW = '2026-06-10 12:00:00';

    /** @return array<string, array{string, ?array{string, ?string, ?string}, string, ?string, ?string}> */
    public static function cases(): array
    {
        return [
            'suspended' => ['suspended', ['active', null, null], 'blocked', 'blocked', null],
            'closed' => ['closed', null, 'blocked', 'blocked', null],
            'no subscription' => ['active', null, 'read_only', 'read_only', null],
            'trial running' => [
                'active', ['trial', '2026-06-20 00:00:00', null], 'full', 'trial', '2026-06-20 00:00:00',
            ],
            'trial ended' => ['active', ['trial', '2026-06-10 12:00:00', null], 'read_only', 'read_only', null],
            'active open-ended' => ['active', ['active', null, null], 'full', null, null],
            'active paid' => ['active', ['active', null, '2026-07-01 00:00:00'], 'full', null, null],
            'period ended, in grace' => [
                'active', ['active', null, '2026-06-05 00:00:00'], 'full', 'past_due', '2026-06-12 00:00:00',
            ],
            'past due after grace' => [
                'active', ['past_due', null, '2026-06-01 00:00:00'], 'read_only', 'read_only', null,
            ],
            'past due, no date' => ['active', ['past_due', null, null], 'read_only', 'read_only', null],
            'expired' => ['active', ['expired', null, '2026-07-01 00:00:00'], 'read_only', 'read_only', null],
            'cancelled' => ['active', ['cancelled', null, null], 'read_only', 'read_only', null],
        ];
    }

    /** @param ?array{string, ?string, ?string} $subscription */
    #[DataProvider('cases')]
    public function testModeAndBanner(
        string $admin,
        ?array $subscription,
        string $mode,
        ?string $banner,
        ?string $endsAt
    ): void {
        $time = static fn (?string $at): ?DateTimeImmutable => $at === null ? null : new DateTimeImmutable($at);
        $result = AccessPolicy::evaluate($admin, $subscription === null ? null : [
            'status' => $subscription[0],
            'trial_ends_at' => $time($subscription[1]),
            'current_period_end' => $time($subscription[2]),
        ], 7, new DateTimeImmutable(self::NOW));
        self::assertSame($mode, $result['mode']);
        self::assertSame($banner, $result['banner']['kind'] ?? null);
        self::assertSame($endsAt, ($result['banner']['ends_at'] ?? null)?->format('Y-m-d H:i:s'));
    }

    public function testZeroGraceDaysTurnsReadOnlyWhenThePeriodEnds(): void
    {
        $result = AccessPolicy::evaluate('active', [
            'status' => 'active', 'trial_ends_at' => null,
            'current_period_end' => new DateTimeImmutable('2026-06-10 11:59:59'),
        ], 0, new DateTimeImmutable(self::NOW));
        self::assertSame('read_only', $result['mode']);
    }
}
