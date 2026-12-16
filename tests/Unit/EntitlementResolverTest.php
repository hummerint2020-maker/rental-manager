<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RentalManager\Modules\Platform\Domain\EntitlementResolver;

final class EntitlementResolverTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-06-01 12:00:00');
    }

    public function testPlanValuesWithEveryKeyFilled(): void
    {
        $values = EntitlementResolver::resolve(['units.max' => 10, 'receipts.qr' => 1], [], $this->now);
        self::assertSame(
            ['units.max' => 10, 'users.max' => 0, 'storage.mb' => 0, 'reports.advanced' => 0, 'receipts.qr' => 1],
            $values
        );
    }

    public function testOverrideReplacesNeverAdds(): void
    {
        $values = EntitlementResolver::resolve(['units.max' => 10], [$this->override('units.max', 3)], $this->now);
        self::assertSame(3, $values['units.max']);
    }

    public function testExpiredAndRevokedOverridesAreIgnored(): void
    {
        $values = EntitlementResolver::resolve(['units.max' => 10, 'users.max' => 2], [
            $this->override('units.max', 99, '2026-06-01 12:00:00'),
            $this->override('users.max', 9, null, true),
        ], $this->now);
        self::assertSame(10, $values['units.max']);
        self::assertSame(2, $values['users.max']);
    }

    public function testNewestLiveOverrideWins(): void
    {
        $values = EntitlementResolver::resolve(['units.max' => 10], [
            $this->override('units.max', 20, '2026-07-01 00:00:00'),
            $this->override('units.max', 30),
            $this->override('units.max', 40, '2026-05-01 00:00:00'),
        ], $this->now);
        self::assertSame(30, $values['units.max']);
    }

    public function testUnknownOverrideKeyIsDropped(): void
    {
        $values = EntitlementResolver::resolve([], [$this->override('nope', 5)], $this->now);
        self::assertArrayNotHasKey('nope', $values);
    }

    public function testUnknownKeyIsRejected(): void
    {
        EntitlementResolver::assertKnown('storage.mb');
        $this->expectException(InvalidArgumentException::class);
        EntitlementResolver::assertKnown('storage.gb');
    }

    /** @return array{key: string, value: int, expires_at: ?DateTimeImmutable, revoked: bool} */
    private function override(string $key, int $value, ?string $expires = null, bool $revoked = false): array
    {
        return [
            'key' => $key,
            'value' => $value,
            'expires_at' => $expires === null ? null : new DateTimeImmutable($expires),
            'revoked' => $revoked,
        ];
    }
}
