<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Application;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Api\ChargeLine;
use RentalManager\Modules\Billing\Api\ChargeRef;
use RentalManager\Modules\Billing\Api\ChargeScheduler;
use RentalManager\Modules\Leasing\Domain\Amendment;
use RentalManager\Modules\Leasing\Domain\Contract;
use RentalManager\Modules\Leasing\Domain\ContractStatus;
use RentalManager\Modules\Leasing\Domain\OpeningBalance;
use RentalManager\Modules\Leasing\Domain\OpeningLine;
use RentalManager\Modules\Renters\Api\RenterRegistry;
use RentalManager\Modules\Settings\Api\AccountRules;
use RentalManager\Modules\Units\Api\UnitRegistry;

/**
 * GET /contracts and GET /contracts/{id} (PLAN T4.6). Renters see only their own contracts, and never drafts or
 * discarded ones; anything else answers 404.
 */
final class ContractReads
{
    /** What a renter may see of their own contracts. */
    private const RENTER_STATUSES = ['active', 'terminated', 'ended'];

    public function __construct(
        private readonly ContractStore $contracts,
        private readonly UnitRegistry $units,
        private readonly RenterRegistry $renters,
        private readonly ChargeScheduler $charges,
        private readonly OpeningStore $openings,
        private readonly AmendmentStore $amendments,
        private readonly AccountRules $rules,
        private readonly AccountContext $context,
        private readonly Clock $clock
    ) {
    }

    /**
     * @param list<string> $statuses
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function list(array $statuses, ?string $unitId, ?string $renterId, int $offset, int $limit): array
    {
        $unit = $unitId === null ? null : $this->units->byPublicId($unitId)?->id;
        $renter = $renterId === null ? null : $this->renters->byPublicId($renterId)?->id;
        if (($unitId !== null && $unit === null) || ($renterId !== null && $renter === null)) {
            return [[], 0];
        }
        if ($this->isRenter()) {
            $own = (int) $this->context->renterId;
            if ($renter !== null && $renter !== $own) {
                return [[], 0];
            }
            $renter = $own;
            $statuses = $statuses === []
                ? self::RENTER_STATUSES
                : array_values(array_intersect($statuses, self::RENTER_STATUSES));
            if ($statuses === []) {
                return [[], 0];
            }
        }
        [$page, $total] = $this->contracts->search($statuses, $unit, $renter, $offset, $limit);
        return [$this->views($page), $total];
    }

    /** @return array<string, mixed> the contract with its opening balance, amendments and charges */
    public function detail(string $publicId): array
    {
        $contract = $this->load($publicId);
        $currency = $contract->terms()->rent->currency;
        $opening = $this->isRenter() ? null : $this->openings->of($contract->id, $currency);
        return $this->views([$contract])[0] + [
            'opening_balance' => $opening === null ? null : self::opening($opening),
            'amendments' => array_map(static fn (Amendment $amendment): array => [
                'id' => $amendment->publicId,
                'effective_date' => $amendment->effectiveDate->value,
                'rent' => self::money($amendment->rent),
                'charges_replaced' => $amendment->chargesReplaced,
                'created_at' => self::instant($amendment->createdAt),
            ], $this->amendments->ofContract($contract->id)),
            'charges' => array_map(self::charge(...), $this->charges->chargesOf($contract->id)),
        ];
    }

    /** A contract the caller may see. */
    public function load(string $publicId): Contract
    {
        $contract = $this->contracts->find($publicId);
        if ($contract === null || !$this->visible($contract)) {
            throw new NotFound('not_found', 'Contract not found.');
        }
        return $contract;
    }

    /**
     * @param list<ChargeLine> $lines
     * @return list<array<string, mixed>>
     */
    public static function lines(array $lines): array
    {
        return array_map(static fn (ChargeLine $line): array => [
            'type' => $line->type,
            'period_start' => $line->periodStart?->value,
            'period_end' => $line->periodEnd?->value,
            'due_date' => $line->dueDate->value,
            'amount' => self::money($line->amount),
            'description' => $line->description,
        ], $lines);
    }

    /** @return array{amount: int, currency: string} */
    public static function money(Money $value): array
    {
        return ['amount' => $value->amount, 'currency' => $value->currency];
    }

    /** @return array<string, mixed> */
    public static function opening(OpeningBalance $opening): array
    {
        $money = static fn (?Money $value): ?array => $value === null ? null : self::money($value);
        return [
            'arrears' => array_map(static fn (OpeningLine $line): array => [
                'description' => $line->description,
                'due_date' => $line->dueDate->value,
                'amount' => self::money($line->amount),
            ], $opening->arrears),
            'deposit_held' => $money($opening->depositHeld),
            'credit' => $money($opening->credit),
        ];
    }

    /**
     * @param list<Contract> $contracts
     * @return list<array<string, mixed>>
     */
    private function views(array $contracts): array
    {
        $units = $this->units->byIds(array_map(static fn (Contract $c): int => $c->terms()->unitId, $contracts));
        $renters = $this->renters->byIds(
            array_map(static fn (Contract $c): int => $c->terms()->renterId, $contracts)
        );
        $renewed = $this->contracts->renewed(array_map(static fn (Contract $c): int => $c->id, $contracts));
        $today = $this->clock->today(new DateTimeZone($this->rules->current()->timezone));
        $views = [];
        foreach ($contracts as $contract) {
            $terms = $contract->terms();
            $unit = $units[$terms->unitId] ?? null;
            $renter = $renters[$terms->renterId] ?? null;
            $source = $contract->renewsContractId === null
                ? null
                : $this->contracts->findById($contract->renewsContractId);
            $views[] = [
                'id' => $contract->publicId,
                'status' => $contract->status()->value,
                'state' => $contract->state($today),
                'unit' => $unit === null ? null : ['id' => $unit->publicId, 'name' => $unit->name],
                'renter' => $renter === null ? null : ['id' => $renter->publicId, 'name' => $renter->fullName],
                'start_date' => $terms->startDate->value,
                'end_date' => $terms->endDate->value,
                'tracking_start_date' => $terms->trackingStartDate?->value,
                'termination_date' => $contract->terminationDate()?->value,
                'rent' => self::money($terms->rent),
                'frequency' => $terms->frequency,
                'due_day' => $terms->dueDay,
                'grace_days' => $terms->graceDays,
                'late_fee_type' => $terms->lateFeeType->value,
                'late_fee_value' => $terms->lateFeeValue,
                'increase_type' => $terms->increaseType,
                'increase_value' => $terms->increaseValue,
                'deposit' => self::money($terms->deposit),
                'deposit_carried_over' => $terms->depositCarriedOver,
                'terms' => $terms->text,
                'renews_contract_id' => $source?->publicId,
                'renewed' => in_array($contract->id, $renewed, true),
                'activated_at' => $contract->activatedAt() === null ? null : self::instant($contract->activatedAt()),
                'closed_at' => $contract->closedAt() === null ? null : self::instant($contract->closedAt()),
            ];
        }
        return $views;
    }

    /** @return array<string, mixed> */
    private static function charge(ChargeRef $charge): array
    {
        return [
            'id' => $charge->publicId,
            'type' => $charge->type,
            'status' => $charge->status,
            'period_start' => $charge->periodStart?->value,
            'period_end' => $charge->periodEnd?->value,
            'due_date' => $charge->dueDate->value,
            'amount' => self::money($charge->amount),
            'paid' => self::money($charge->paid),
            'description' => $charge->description,
        ];
    }

    private function isRenter(): bool
    {
        return $this->context->renterId !== null && $this->context->role === 'renter';
    }

    private function visible(Contract $contract): bool
    {
        return !$this->isRenter() || (
            $contract->terms()->renterId === $this->context->renterId
            && in_array($contract->status()->value, self::RENTER_STATUSES, true)
        );
    }

    private static function instant(DateTimeImmutable $value): string
    {
        return $value->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM);
    }
}
