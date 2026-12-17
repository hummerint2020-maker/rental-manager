<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\ChargeStatus;
use RentalManager\Modules\Billing\Domain\Deposit\DepositSettlement;
use RentalManager\Modules\Billing\Domain\Deposit\SettlementLineType;
use RentalManager\Modules\Billing\Domain\Deposit\SettlementPlan;
use RentalManager\Modules\Billing\Domain\Deposit\SettlementStatus;
use RentalManager\Modules\Billing\Domain\Party;
use RentalManager\Modules\Billing\Domain\Tenancy;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * What staff read of deposits (PLAN T7.1): the held deposits list, one contract's deposit, and a settlement with
 * what it would do (a draft, from what is held and owed now) or did (finalized or reversed, as it was fixed).
 */
final class DepositReads
{
    public function __construct(
        private readonly DepositStore $settlements,
        private readonly DepositChains $chains,
        private readonly ChargeStore $charges,
        private readonly TransactionStore $transactions,
        private readonly Parties $parties,
        private readonly StaffNames $staff,
        private readonly AccountRules $rules,
        private readonly Clock $clock
    ) {
    }

    /**
     * Contracts that hold a deposit and have not settled it, largest first; a draft settlement keeps a contract
     * listed.
     *
     * @return array{list<array<string, mixed>>, int}
     */
    public function held(int $offset, int $limit): array
    {
        $held = $this->chains->allHeld();
        $current = $this->settlements->currentOf(array_keys($held));
        $rows = [];
        foreach ($held as $contractId => $row) {
            $settlement = $current[$contractId] ?? null;
            if ($settlement?->status() === SettlementStatus::Finalized) {
                continue;
            }
            if ($row['amount'] === 0 && $settlement === null) {
                continue;
            }
            $rows[$contractId] = $row;
        }
        uasort($rows, static fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);
        $total = count($rows);
        $page = array_slice($rows, $offset, $limit, true);
        $tenancies = $this->parties->tenancies(array_keys($page));
        $renterIds = array_map(static fn (array $row): int => $row['renter_id'], $page);
        $renters = $this->parties->byIds(array_values($renterIds));
        $currency = $this->rules->current()->currency;
        $items = [];
        foreach ($page as $contractId => $row) {
            $tenancy = $tenancies[$contractId] ?? null;
            $settlement = $current[$contractId] ?? null;
            $items[] = [
                'contract' => $this->contractView($tenancy),
                'renter' => self::party($renters[$row['renter_id']] ?? null),
                'held' => self::money(new Money($row['amount'], $currency)),
                'settlement' => $settlement === null ? null : [
                    'id' => $settlement->publicId,
                    'status' => $settlement->status()->value,
                ],
            ];
        }
        return [$items, $total];
    }

    /** @return array<string, mixed> one contract's deposit: held now, where it went, and its settlement */
    public function contract(string $contractPublicId): array
    {
        $tenancy = $this->parties->tenancy($contractPublicId)
            ?? throw new NotFound('not_found', 'Contract not found.');
        $movedTo = $this->chains->movedTo($tenancy->contractId);
        $settlement = $this->settlements->current($tenancy->contractId);
        $currency = $this->rules->current()->currency;
        $held = $settlement?->status() === SettlementStatus::Finalized
            ? new Money(0, $currency)
            : new Money($this->chains->held($tenancy->contractId), $currency);
        $moved = $movedTo === null ? null : ($this->parties->tenancies([$movedTo])[$movedTo] ?? null);
        return [
            'contract' => $this->contractView($tenancy),
            'held' => self::money($held),
            'moved_to' => $moved === null ? null : ['id' => $moved->contractPublicId],
            'settlement' => $settlement === null ? null : [
                'id' => $settlement->publicId,
                'status' => $settlement->status()->value,
            ],
            'warnings' => $tenancy->status === 'active' ? ['contract_current'] : [],
        ];
    }

    /** @return array<string, mixed> */
    public function settlement(string $publicId): array
    {
        $settlement = $this->settlements->find($publicId)
            ?? throw new NotFound('not_found', 'Deposit settlement not found.');
        $tenancy = $this->parties->tenancies([$settlement->contractId])[$settlement->contractId] ?? null;
        $chain = $this->chains->chain($settlement->contractId);
        $draft = $settlement->status() === SettlementStatus::Draft;
        $currency = $settlement->currency;
        $chargeIds = [];
        foreach ($settlement->lines() as $line) {
            if ($line->chargeId !== null) {
                $chargeIds[] = $line->chargeId;
            }
        }
        $charges = [];
        foreach ($this->charges->byIds($chargeIds) as $charge) {
            $charges[$charge->id] = $charge;
        }
        $types = [];
        $owed = [];
        foreach ($settlement->lines() as $line) {
            $types[] = $line->type;
            $charge = $line->chargeId === null ? null : ($charges[$line->chargeId] ?? null);
            $owed[] = $line->amount ?? ($charge === null || $charge->status() !== ChargeStatus::Open
                ? new Money(0, $currency)
                : $charge->remaining());
        }
        $held = $settlement->held() ?? new Money($this->chains->held($settlement->contractId), $currency);
        $plan = SettlementPlan::of($held, $types, $owed);
        $applied = [];
        foreach ($settlement->lines() as $index => $line) {
            if ($line->type !== SettlementLineType::UnpaidCharge) {
                $applied[$index] = null;
            } elseif ($draft) {
                $applied[$index] = $plan->applied[$index];
            } else {
                $transaction = $line->transactionId === null ? null : $this->transactions->byId($line->transactionId);
                $applied[$index] = $transaction?->amount ?? new Money(0, $currency);
            }
        }
        $today = $this->today();
        $lines = [];
        foreach ($settlement->lines() as $index => $line) {
            $charge = $line->chargeId === null ? null : ($charges[$line->chargeId] ?? null);
            $lines[] = [
                'type' => $line->type->value,
                'description' => $line->description,
                'amount' => self::money($owed[$index]),
                'charge' => $charge === null ? null : ChargeView::of($charge, $today),
                'applied' => $applied[$index] === null ? null : self::money($applied[$index]),
            ];
        }
        $refund = $settlement->refundTransactionId() === null
            ? null
            : $this->transactions->byId($settlement->refundTransactionId());
        $renter = $this->renter($settlement->renterId);
        return [
            'id' => $settlement->publicId,
            'status' => $settlement->status()->value,
            'contract' => $this->contractView($tenancy),
            'renter' => $renter,
            'held' => self::money($held),
            'settled_on' => $settlement->settledOn()?->value,
            'refund_method' => $settlement->refundMethod()?->value,
            'refund_reference' => $settlement->refundReference(),
            'note' => $settlement->note(),
            'lines' => $lines,
            'deductions' => self::money($plan->deductions),
            'refund' => self::money($settlement->refund() ?? $plan->refund),
            'shortfall' => self::money($settlement->shortfall() ?? $plan->shortfall),
            'refund_transaction' => $refund === null ? null : [
                'id' => $refund->publicId,
                'status' => $refund->status()->value,
            ],
            'open_charges' => $draft ? $this->openCharges($settlement, $chain, $today) : [],
            'warnings' => $draft && $tenancy?->status === 'active' ? ['contract_current'] : [],
            'finalized_at' => self::time($settlement->finalizedAt()),
            'finalized_by' => $this->name($settlement->finalizedBy()),
            'reversed_at' => self::time($settlement->reversedAt()),
            'reversed_by' => $this->name($settlement->reversedBy()),
            'reverse_reason' => $settlement->reverseReason(),
            'created_at' => self::time($settlement->createdAt),
        ];
    }

    /**
     * Charges a draft may take from the deposit: open ones with money owed, of the contracts whose deposit this is.
     *
     * @param list<int> $chain
     * @return list<array<string, mixed>>
     */
    private function openCharges(DepositSettlement $settlement, array $chain, LocalDate $today): array
    {
        $found = [];
        foreach ($chain as $contractId) {
            foreach ($this->charges->ofContract($contractId) as $charge) {
                if (DepositSettlements::chargeProblem($charge, $settlement, $chain) === null) {
                    $found[] = $charge;
                }
            }
        }
        usort($found, static fn (Charge $a, Charge $b): int => [$a->dueDate->value, $a->id]
            <=> [$b->dueDate->value, $b->id]);
        return array_map(static fn (Charge $charge): array => ChargeView::of($charge, $today), $found);
    }

    /** @return array<string, mixed>|null */
    private function contractView(?Tenancy $tenancy): ?array
    {
        return $tenancy === null ? null : [
            'id' => $tenancy->contractPublicId,
            'unit_name' => $tenancy->unitName,
            'status' => $tenancy->status,
        ];
    }

    /** @return array{id: string, name: string}|null */
    private function renter(int $renterId): ?array
    {
        return self::party($this->parties->byId($renterId));
    }

    /** @return array{id: string, name: string}|null */
    private static function party(?Party $party): ?array
    {
        return $party === null ? null : ['id' => $party->publicId, 'name' => $party->name];
    }

    private function name(?int $userId): ?string
    {
        return $userId === null ? null : $this->staff->name($userId);
    }

    private function today(): LocalDate
    {
        return $this->clock->today(new DateTimeZone($this->rules->current()->timezone));
    }

    private static function time(?DateTimeImmutable $at): ?string
    {
        return $at?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /** @return array{amount: int, currency: string} */
    private static function money(Money $money): array
    {
        return ['amount' => $money->amount, 'currency' => $money->currency];
    }
}
