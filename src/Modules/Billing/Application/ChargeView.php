<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Charge;

/** What the API shows of a charge; amounts in minor units with their currency (AGENTS.md). */
final class ChargeView
{
    /** @return array<string, mixed> */
    public static function of(Charge $charge, LocalDate $today): array
    {
        $money = static fn (\RentalManager\Kernel\Money\Money $value): array => [
            'amount' => $value->amount,
            'currency' => $value->currency,
        ];
        return [
            'id' => $charge->publicId,
            'type' => $charge->type->value,
            'status' => $charge->status()->value,
            'state' => $charge->state($today),
            'period_start' => $charge->periodStart?->value,
            'period_end' => $charge->periodEnd()?->value,
            'due_date' => $charge->dueDate->value,
            'amount' => $money($charge->amount()),
            'paid' => $money($charge->paid()),
            'remaining' => $money($charge->remaining()),
            'partially_paid' => $charge->partiallyPaid(),
            'description' => $charge->description,
            'waived' => $charge->waived() === null ? null : $money($charge->waived()),
            'waive_reason' => $charge->waiveReason(),
        ];
    }
}
