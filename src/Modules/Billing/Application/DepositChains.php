<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use LogicException;
use RentalManager\Modules\Billing\Domain\ChargeType;

/**
 * Which contracts a deposit belongs to. A renewal that keeps the deposit takes over what the renewed contract
 * held (DOMAIN §6, §12), so a contract's deposit is its own plus that of every contract it renewed that way, and
 * a contract whose deposit moved on holds nothing itself.
 */
final class DepositChains
{
    private const DEPTH_MAX = 100;

    public function __construct(
        private readonly DepositTransfers $transfers,
        private readonly ChargeStore $charges,
        private readonly DepositStore $deposits
    ) {
    }

    /**
     * The contract and the contracts whose deposit moved into it, newest first.
     *
     * @return list<int>
     */
    public function chain(int $contractId): array
    {
        $chain = [$contractId];
        $current = $contractId;
        while (($from = $this->transfers->from($current)) !== null) {
            if (in_array($from, $chain, true) || count($chain) >= self::DEPTH_MAX) {
                throw new LogicException('Deposit transfers of contract ' . $contractId . ' loop.');
            }
            $chain[] = $from;
            $current = $from;
        }
        return $chain;
    }

    /** The contract this one's deposit moved to, if it moved. */
    public function movedTo(int $contractId): ?int
    {
        return $this->transfers->to($contractId);
    }

    /** The contract that holds this one's deposit now: itself, or the last renewal it moved to. */
    public function holder(int $contractId): int
    {
        $seen = [$contractId];
        $current = $contractId;
        while (($to = $this->transfers->to($current)) !== null) {
            if (in_array($to, $seen, true) || count($seen) >= self::DEPTH_MAX) {
                throw new LogicException('Deposit transfers of contract ' . $contractId . ' loop.');
            }
            $seen[] = $to;
            $current = $to;
        }
        return $current;
    }

    /**
     * Deposit charges of the given contracts.
     *
     * @param list<int> $chain
     * @return list<int>
     */
    public function depositCharges(array $chain): array
    {
        $ids = [];
        foreach ($chain as $contractId) {
            foreach ($this->charges->ofContract($contractId) as $charge) {
                if ($charge->type === ChargeType::Deposit) {
                    $ids[] = $charge->id;
                }
            }
        }
        return $ids;
    }

    /** What the contract holds now, without locks, for reading (in minor units of the account currency). */
    public function held(int $contractId): int
    {
        if ($this->movedTo($contractId) !== null) {
            return 0;
        }
        $sum = 0;
        foreach ($this->deposits->heldByContract($this->chain($contractId)) as $row) {
            $sum += $row['amount'];
        }
        return $sum;
    }

    /**
     * What every holding contract of the account holds now, transfers folded in; contracts that hold nothing and
     * had nothing are left out.
     *
     * @return array<int, array{renter_id: int, amount: int}> by holding contract id
     */
    public function allHeld(): array
    {
        $moves = $this->transfers->all();
        $held = [];
        foreach ($this->deposits->heldByContract(null) as $contractId => $row) {
            $holder = $contractId;
            $steps = 0;
            while (isset($moves[$holder]) && $steps++ < self::DEPTH_MAX) {
                $holder = $moves[$holder];
            }
            $held[$holder] = [
                'renter_id' => $row['renter_id'],
                'amount' => ($held[$holder]['amount'] ?? 0) + $row['amount'],
            ];
        }
        ksort($held);
        return $held;
    }
}
