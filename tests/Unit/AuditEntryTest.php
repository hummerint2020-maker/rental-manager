<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Audit\AuditEntry;
use RentalManager\Kernel\Audit\AuditRequest;

final class AuditEntryTest extends TestCase
{
    public function testDiffSeparatesMissingAndNullAndKeepsOnlyChangedFields(): void
    {
        $changes = AuditEntry::diff(
            ['removed' => null, 'same' => ['amount' => 4], 'updated' => 0],
            ['added' => null, 'same' => ['amount' => 4], 'updated' => '0']
        );
        self::assertSame([
            'removed' => ['before' => null],
            'updated' => ['before' => 0, 'after' => '0'],
            'added' => ['after' => null],
        ], $changes);
    }

    public function testEntriesFreezeMetadataAndRejectInvalidIdentity(): void
    {
        $metadata = (object) ['reason' => 'first'];
        $entry = new AuditEntry('payment.approve', 'payment', 3, [], [], ['detail' => $metadata]);
        $metadata->reason = 'later';
        self::assertSame('{"detail":{"reason":"first"}}', $entry->metaJson);
        self::assertSame('{}', $entry->diffJson);
        $this->expectException(InvalidArgumentException::class);
        new AuditEntry('', 'payment', 3, [], [], []);
    }

    public function testRequestRejectsInvalidPeerAddress(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AuditRequest('request-1', 'not-an-ip');
    }
}
