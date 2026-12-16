<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Deposit;

use InvalidArgumentException;
use RentalManager\Kernel\Money\Money;

/**
 * One deduction of a settlement. A damage or other line has its own positive amount. An unpaid_charge line names
 * a charge and has no amount of its own while the settlement is a draft: what is owed on the charge is read when
 * the settlement is finalized and kept then, with the deposit_application transaction that paid it.
 */
final class SettlementLine
{
    public const DESCRIPTION_MAX = 255;

    public function __construct(
        public readonly SettlementLineType $type,
        public readonly ?string $description,
        public readonly ?Money $amount,
        public readonly ?int $chargeId = null,
        public readonly ?int $transactionId = null
    ) {
        if ($type === SettlementLineType::UnpaidCharge) {
            if ($chargeId === null || $chargeId < 1) {
                throw new InvalidArgumentException('An unpaid_charge line names a charge.');
            }
        } elseif ($chargeId !== null || $amount === null || $amount->amount <= 0) {
            throw new InvalidArgumentException('A damage or other line has a positive amount and no charge.');
        }
        if ($description !== null && ($description === '' || mb_strlen($description) > self::DESCRIPTION_MAX)) {
            throw new InvalidArgumentException('A description is 1 to 255 characters.');
        }
    }

    /** The same line with what was owed on its charge and the transaction that paid it from the deposit. */
    public function settled(Money $owed, ?int $transactionId): self
    {
        return new self($this->type, $this->description, $owed, $this->chargeId, $transactionId);
    }
}
