<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RentalManager\Modules\Reporting\Application\ReportDocument;
use RentalManager\Modules\Reporting\Application\ReportTable;

final class ReportDocumentTest extends TestCase
{
    public function testCsvKeepsFormulaLikeTextAsTextAndHtmlEscapesEveryValue(): void
    {
        $table = new ReportTable(
            'Overdue',
            'overdue',
            'EGP',
            ['As of 2026-12-17'],
            [['label' => 'Renter', 'end' => false], ['label' => 'Amount', 'end' => true]],
            [
                ['=HYPERLINK("http://x.test")', -125000],
                ['+1 attack', 5],
                ['@SUM(A1)', 0],
                ['<script>alert(1)</script>', 100],
            ]
        );

        $csv = ReportDocument::csv($table);
        self::assertStringContainsString("\"'=HYPERLINK(\"\"http://x.test\"\")\",-1250.00\n", $csv);
        self::assertStringContainsString("\"'+1 attack\",0.05\n", $csv);
        self::assertStringContainsString("'@SUM(A1),0.00\n", $csv);

        $html = ReportDocument::html($table, 'Owner <b>', 'en');
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('Owner <b>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }
}
