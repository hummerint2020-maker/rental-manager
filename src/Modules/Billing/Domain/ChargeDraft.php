<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

use InvalidArgumentException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/** A charge about to be created: everything but its ids and status. */
final class ChargeDraft
{
    public const DESCRIPTION_MAX = 190;

    public function __construct(
        public readonly ChargeType $type,
        public readonly int $renterId,
        public readonly ?int $contractId,
        public readonly ?int $unitId,
        public readonly ?LocalDate $periodStart,
        public readonly ?LocalDate $periodEnd,
        public readonly LocalDate $dueDate,
        public readonly Money $amount,
        public readonly int $graceDays,
        public readonly ?string $description = null,
        public readonly ?int $sourceChargeId = null,
        public readonly ?int $lateFeeStage = null
    ) {
        if ($amount->amount <= 0) {
            throw new InvalidArgumentException('A charge amount must be positive.');
        }
        if ($renterId < 1 || ($contractId !== null && $contractId < 1) || ($unitId !== null && $unitId < 1)) {
            throw new InvalidArgumentException('Charge links must be positive ids.');
        }
        if (($periodStart === null) !== ($periodEnd === null)) {
            throw new InvalidArgumentException('A period has both a start and an end, or neither.');
        }
        if ($periodStart !== null && $periodEnd !== null && $periodStart->compare($periodEnd) > 0) {
            throw new InvalidArgumentException('A period cannot end before it starts.');
        }
        if ($graceDays < 0) {
            throw new InvalidArgumentException('Grace days cannot be negative.');
        }
        if (($type === ChargeType::LateFee) !== ($sourceChargeId !== null && $lateFeeStage !== null)) {
            throw new InvalidArgumentException('A late fee, and only a late fee, names its source charge and stage.');
        }
        if ($description !== null && mb_strlen($description) > self::DESCRIPTION_MAX) {
            throw new InvalidArgumentException('The charge description is too long.');
        }
    }
}
