<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Application\Statement;
use RentalManager\Modules\Billing\Application\StatementDocument;
use RentalManager\Modules\Billing\Domain\StatementAllocation;
use RentalManager\Modules\Billing\Domain\StatementCharge;

/**
 * PLAN T5.8: for any range the statement's closing balance is Σ charges − Σ net allocations − Σ waivers up to
 * `to`, its opening balance the same up to the day before `from`, and the lines carry one into the other.
 */
final class StatementTest extends TestCase
{
    private const ZONE = 'Africa/Cairo';

    public function testRandomLedgersBalanceForAnyRange(): void
    {
        $zone = new DateTimeZone(self::ZONE);
        for ($seed = 1; $seed <= 300; $seed++) {
            mt_srand($seed);
            [$charges, $allocations] = self::history();
            $a = self::day(mt_rand(0, 120));
            $b = self::day(mt_rand(0, 120));
            [$from, $to] = $a <= $b ? [$a, $b] : [$b, $a];
            $withStart = mt_rand(0, 3) > 0;
            $result = Statement::build(
                $charges,
                $allocations,
                $withStart ? new LocalDate($from) : null,
                new LocalDate($to),
                $zone
            );

            self::assertSame(self::expected($charges, $allocations, $to, $zone), $result['closing'], 'seed ' . $seed);
            $before = (new DateTimeImmutable($from))->modify('-1 day')->format('Y-m-d');
            self::assertSame(
                $withStart ? self::expected($charges, $allocations, $before, $zone) : 0,
                $result['opening'],
                'seed ' . $seed
            );
            $balance = $result['opening'];
            $debit = 0;
            $credit = 0;
            $previous = '';
            foreach ($result['lines'] as $line) {
                self::assertIsString($line['date']);
                self::assertGreaterThanOrEqual($previous, $line['date']);
                self::assertLessThanOrEqual($to, $line['date']);
                if ($withStart) {
                    self::assertGreaterThanOrEqual($from, $line['date']);
                }
                $previous = $line['date'];
                $balance += $line['debit'] - $line['credit'];
                $debit += $line['debit'];
                $credit += $line['credit'];
                self::assertSame($balance, $line['balance']);
            }
            self::assertSame($result['closing'], $balance);
            self::assertSame([$debit, $credit], [$result['debit'], $result['credit']]);
        }
    }

    public function testAPaymentCreditLaterAndAReversalLandOnTheirOwnDays(): void
    {
        $zone = new DateTimeZone(self::ZONE);
        $rent = new StatementCharge(
            1,
            'R1',
            'rent',
            '2027-01-01',
            '2027-01-31',
            new LocalDate('2027-01-01'),
            500000,
            null
        );
        $water = new StatementCharge(
            2,
            'W1',
            'utility',
            null,
            null,
            new LocalDate('2027-01-10'),
            30000,
            'مياه',
            10000,
            self::utc('2027-01-20 10:00:00'),
            'خصم'
        );
        // Recorded on 3 January for money received on 2 January; the credit it left went to the water bill on
        // 15 January, and the payment was reversed on 25 January.
        $payment = static fn (int $id, int $charge, int $amount, string $made): StatementAllocation => self::allocation(
            $id,
            1,
            'payment',
            '2027-01-02',
            '2027-01-03 08:00:00',
            $charge,
            $amount,
            $made,
            '2027-01-25 12:00:00'
        );
        $allocations = [$payment(1, 1, 500000, '2027-01-03 08:00:00'), $payment(2, 2, 20000, '2027-01-15 09:00:00')];

        $result = Statement::build([$rent, $water], $allocations, null, new LocalDate('2027-01-31'), $zone);
        $lines = array_map(static fn (array $line): array => [
            $line['date'], $line['kind'], $line['debit'], $line['credit'], $line['balance'],
        ], $result['lines']);
        self::assertSame([
            ['2027-01-01', 'charge', 500000, 0, 500000],
            ['2027-01-02', 'payment', 0, 500000, 0],
            ['2027-01-10', 'charge', 30000, 0, 30000],
            ['2027-01-15', 'credit', 0, 20000, 10000],
            ['2027-01-20', 'waiver', 0, 10000, 0],
            ['2027-01-25', 'reversal', 520000, 0, 520000],
        ], $lines);
        self::assertSame('خصم', $result['lines'][4]['reason']);

        $range = [new LocalDate('2027-01-12'), new LocalDate('2027-01-22')];
        $january = Statement::build([$rent, $water], $allocations, $range[0], $range[1], $zone);
        self::assertSame(30000, $january['opening']);
        self::assertSame(0, $january['closing']);
        self::assertCount(2, $january['lines']);
    }

    public function testTheCsvKeepsTextAsTextAndTheHtmlEscapesEverything(): void
    {
        $statement = [
            'renter' => ['id' => 'R', 'name' => '<img src="https://evil.example/x.png">'],
            'currency' => 'EGP',
            'from' => '2027-01-01',
            'to' => '2027-01-31',
            'opening_balance' => ['amount' => 0, 'currency' => 'EGP'],
            'total_debit' => ['amount' => 75050, 'currency' => 'EGP'],
            'total_credit' => ['amount' => 0, 'currency' => 'EGP'],
            'closing_balance' => ['amount' => 75050, 'currency' => 'EGP'],
            'lines' => [[
                'date' => '2027-01-05',
                'kind' => 'charge',
                'debit' => ['amount' => 75050, 'currency' => 'EGP'],
                'credit' => null,
                'balance' => ['amount' => 75050, 'currency' => 'EGP'],
                'charge' => ['id' => 'C', 'type' => 'utility', 'description' => '=HYPERLINK("https://evil.example")',
                    'period_start' => null, 'period_end' => null, 'due_date' => '2027-01-05'],
                'transaction' => null,
                'charges' => [],
                'reason' => null,
            ]],
            'pending' => [],
        ];
        $csv = StatementDocument::csv($statement, 'en');
        self::assertStringStartsWith("\u{FEFF}Date,Description,Due,Paid,Balance\n", $csv);
        $cell = "\"'=HYPERLINK(\"\"https://evil.example\"\")\"";
        self::assertStringContainsString('2027-01-05,' . $cell . ",750.50,,750.50\n", $csv);
        self::assertStringContainsString("2027-01-31,\"Closing balance\",750.50,0.00,750.50\n", $csv);

        $html = StatementDocument::html($statement, '"><script>alert(1)</script>', 'ar');
        foreach (['<img', '<script', 'src="'] as $markup) {
            self::assertStringNotContainsString($markup, $html);
        }
        self::assertStringContainsString('كشف حساب', $html);
        self::assertStringContainsString("750.50\u{A0}ج.م.", $html);
        self::assertStringContainsString('يناير 2027', $html, 'The statement covers the whole of January.');
    }

    /**
     * @param list<StatementCharge> $charges
     * @param list<StatementAllocation> $allocations
     */
    private static function expected(array $charges, array $allocations, string $upTo, DateTimeZone $zone): int
    {
        $local = static fn (DateTimeImmutable $time): string => $time->setTimezone($zone)->format('Y-m-d');
        $sum = 0;
        foreach ($charges as $charge) {
            if ($charge->dueDate->value <= $upTo) {
                $sum += $charge->amount;
            }
            if ($charge->waivedAt !== null && $local($charge->waivedAt) <= $upTo) {
                $sum -= $charge->waived;
            }
        }
        foreach ($allocations as $allocation) {
            $later = $local($allocation->createdAt) > $local($allocation->transactionCreatedAt);
            $posted = $later ? $local($allocation->createdAt) : $allocation->receivedOn->value;
            if ($posted <= $upTo) {
                $sum -= $allocation->amount;
            }
            if ($allocation->reversedAt !== null && $local($allocation->reversedAt) <= $upTo) {
                $sum += $allocation->amount;
            }
        }
        return $sum;
    }

    /** @return array{list<StatementCharge>, list<StatementAllocation>} */
    private static function history(): array
    {
        $charges = [];
        for ($id = 1, $count = mt_rand(1, 8); $id <= $count; $id++) {
            $amount = mt_rand(1, 50) * 1000;
            $waived = mt_rand(0, 4) === 0 ? mt_rand(1, $amount) : 0;
            $charges[] = new StatementCharge(
                $id,
                'C' . $id,
                ['rent', 'utility', 'other'][mt_rand(0, 2)],
                null,
                null,
                new LocalDate(self::day(mt_rand(0, 100))),
                $amount,
                null,
                $waived,
                $waived > 0 ? self::utc(self::day(mt_rand(0, 120)) . sprintf(' %02d:30:00', mt_rand(0, 23))) : null,
                $waived > 0 ? 'سبب' : null
            );
        }
        $allocations = [];
        for ($id = 1, $count = mt_rand(0, 10); $id <= $count; $id++) {
            $transaction = mt_rand(1, 4);
            $received = mt_rand(0, 100);
            $created = $received + mt_rand(0, 3);
            $made = mt_rand(0, 2) === 0 ? $created + mt_rand(0, 10) : $created;
            $reversed = mt_rand(0, 4) === 0 ? $made + mt_rand(0, 10) : null;
            $allocations[] = self::allocation(
                $id,
                $transaction,
                mt_rand(0, 5) === 0 ? 'opening_credit' : 'payment',
                self::day($received),
                self::day($created) . sprintf(' %02d:00:00', mt_rand(0, 23)),
                mt_rand(1, count($charges)),
                mt_rand(1, 20) * 500,
                self::day($made) . sprintf(' %02d:00:00', mt_rand(0, 23)),
                $reversed === null ? null : self::day($reversed) . ' 23:30:00'
            );
        }
        return [$charges, $allocations];
    }

    private static function allocation(
        int $id,
        int $transaction,
        string $kind,
        string $received,
        string $transactionCreated,
        int $charge,
        int $amount,
        string $created,
        ?string $reversed = null
    ): StatementAllocation {
        return new StatementAllocation(
            $id,
            $transaction,
            'T' . $transaction,
            $kind,
            new LocalDate($received),
            self::utc($transactionCreated),
            'cash',
            null,
            $charge,
            $amount,
            self::utc($created),
            $reversed === null ? null : self::utc($reversed)
        );
    }

    private static function day(int $offset): string
    {
        return (new DateTimeImmutable('2027-01-01'))->modify('+' . $offset . ' days')->format('Y-m-d');
    }

    private static function utc(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
