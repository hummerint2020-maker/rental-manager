<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\StatementAllocation;
use RentalManager\Modules\Billing\Domain\StatementCharge;

/**
 * The renter statement's lines and balances (PLAN T5.8). The balance is what the renter owes: charges add to it on
 * their due date, and every allocation, waiver and reversal moves it on the day it happened in the account's time
 * zone. An allocation counts on its transaction's date when it was made with the transaction, and on its own date
 * when credit was put towards a charge later. A reversal adds back what the reversed transaction had paid. So for
 * any range, closing = Σ charges − Σ net allocations − Σ waivers up to `to`, and opening is the same at `from`.
 * Money kept as credit and refunds of it do not change the balance.
 */
final class Statement
{
    private const RANK = ['charge' => 0, 'waiver' => 1, 'allocation' => 2, 'credit' => 3, 'reversal' => 4];

    /**
     * @param list<StatementCharge> $charges
     * @param list<StatementAllocation> $allocations
     * @return array{opening: int, closing: int, debit: int, credit: int, lines: list<array<string, mixed>>}
     */
    public static function build(
        array $charges,
        array $allocations,
        ?LocalDate $from,
        LocalDate $to,
        DateTimeZone $zone
    ): array {
        $byId = [];
        $events = [];
        foreach ($charges as $charge) {
            $byId[$charge->id] = $charge;
            $events[] = [
                'date' => $charge->dueDate->value, 'rank' => self::RANK['charge'], 'order' => $charge->id,
                'kind' => 'charge', 'debit' => $charge->amount, 'credit' => 0, 'charge' => self::charge($charge),
                'transaction' => null, 'charges' => [], 'reason' => null,
            ];
            if ($charge->waived > 0 && $charge->waivedAt !== null) {
                $events[] = [
                    'date' => self::day($charge->waivedAt, $zone), 'rank' => self::RANK['waiver'],
                    'order' => $charge->id, 'kind' => 'waiver', 'debit' => 0, 'credit' => $charge->waived,
                    'charge' => self::charge($charge), 'transaction' => null, 'charges' => [],
                    'reason' => $charge->waiveReason,
                ];
            }
        }
        $groups = [];
        foreach ($allocations as $allocation) {
            $later = self::day($allocation->createdAt, $zone) > self::day($allocation->transactionCreatedAt, $zone);
            $kind = $later ? 'credit' : $allocation->kind;
            $date = $later ? self::day($allocation->createdAt, $zone) : $allocation->receivedOn->value;
            self::add($groups, $kind, self::RANK[$later ? 'credit' : 'allocation'], $date, $allocation, $byId, false);
            if ($allocation->reversedAt !== null) {
                $day = self::day($allocation->reversedAt, $zone);
                self::add($groups, 'reversal', self::RANK['reversal'], $day, $allocation, $byId, true);
            }
        }
        foreach ($groups as $group) {
            $events[] = $group;
        }
        usort($events, static fn (array $a, array $b): int => [$a['date'], $a['rank'], $a['order']]
            <=> [$b['date'], $b['rank'], $b['order']]);

        $opening = 0;
        $balance = 0;
        $debit = 0;
        $credit = 0;
        $lines = [];
        foreach ($events as $event) {
            if ($event['date'] > $to->value) {
                break;
            }
            $balance += $event['debit'] - $event['credit'];
            if ($from !== null && $event['date'] < $from->value) {
                $opening = $balance;
                continue;
            }
            $debit += $event['debit'];
            $credit += $event['credit'];
            unset($event['rank'], $event['order']);
            $event['balance'] = $balance;
            $lines[] = $event;
        }
        return [
            'opening' => $opening, 'closing' => $balance, 'debit' => $debit, 'credit' => $credit, 'lines' => $lines,
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $groups
     * @param array<int, StatementCharge> $charges
     * @param-out array<string, array<string, mixed>> $groups
     */
    private static function add(
        array &$groups,
        string $kind,
        int $rank,
        string $date,
        StatementAllocation $allocation,
        array $charges,
        bool $reversal
    ): void {
        $key = $kind . '|' . $allocation->transactionId . '|' . $date;
        $groups[$key] ??= [
            'date' => $date, 'rank' => $rank, 'order' => $allocation->id, 'kind' => $kind, 'debit' => 0,
            'credit' => 0, 'charge' => null, 'transaction' => [
                'id' => $allocation->transactionPublicId,
                'kind' => $allocation->kind,
                'method' => $allocation->method,
                'reference' => $allocation->reference,
            ], 'charges' => [], 'reason' => null,
        ];
        /** @var int $amount */
        $amount = $groups[$key][$reversal ? 'debit' : 'credit'];
        $groups[$key][$reversal ? 'debit' : 'credit'] = $amount + $allocation->amount;
        $charge = $charges[$allocation->chargeId] ?? null;
        if ($charge !== null) {
            /** @var list<array<string, mixed>> $list */
            $list = $groups[$key]['charges'];
            $list[] = self::charge($charge) + ['amount' => $allocation->amount];
            $groups[$key]['charges'] = $list;
        }
    }

    /** @return array<string, mixed> */
    private static function charge(StatementCharge $charge): array
    {
        return [
            'id' => $charge->publicId,
            'type' => $charge->type,
            'description' => $charge->description,
            'period_start' => $charge->periodStart,
            'period_end' => $charge->periodEnd,
            'due_date' => $charge->dueDate->value,
        ];
    }

    private static function day(DateTimeImmutable $time, DateTimeZone $zone): string
    {
        return $time->setTimezone($zone)->format('Y-m-d');
    }
}
