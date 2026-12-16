<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Party;
use RentalManager\Modules\Billing\Domain\PaymentMethod;
use RentalManager\Modules\Billing\Domain\Receipt;
use RentalManager\Modules\Billing\Domain\ReceiptStatus;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * An owner or manager records money a renter paid them (PLAN T5.2). The route needs an Idempotency-Key, so a
 * double submit posts one transaction. Returns the payment's public id.
 */
final class RecordPayment
{
    public const MAX_LINES = 100;

    public function __construct(
        private readonly UnitOfWork $work,
        private readonly PaymentPosting $posting,
        private readonly ChargeStore $charges,
        private readonly Parties $parties,
        private readonly ReceiptStore $receipts,
        private readonly AccountRules $rules,
        private readonly Clock $clock
    ) {
    }

    /** @return list<string> */
    public static function methods(): array
    {
        return PaymentMethod::values();
    }

    /**
     * @param list<array{charge_id: string, amount: Money}>|null $split null to pay the oldest charges first
     */
    public function record(
        string $renterId,
        Money $amount,
        LocalDate $receivedOn,
        string $method,
        ?string $reference,
        ?array $split,
        ?string $replacesId = null
    ): string {
        return $this->work->run(function () use (
            $renterId,
            $amount,
            $receivedOn,
            $method,
            $reference,
            $split,
            $replacesId
        ): string {
            $rules = $this->rules->current();
            $errors = [];
            $renter = $this->parties->find($renterId);
            if ($renter === null) {
                $errors['renter_id'] = 'not_found';
            }
            if ($amount->currency !== $rules->currency) {
                $errors['amount'] = 'currency_mismatch';
            }
            if ($receivedOn->compare($this->clock->today(new DateTimeZone($rules->timezone))) > 0) {
                $errors['received_on'] = 'too_large';
            }
            $lines = [];
            foreach ($split ?? [] as $index => $line) {
                $charge = $this->charges->find($line['charge_id']);
                if ($charge === null) {
                    $errors['allocations.' . $index . '.charge_id'] = 'not_found';
                    continue;
                }
                if ($line['amount']->currency !== $rules->currency) {
                    $errors['allocations.' . $index . '.amount'] = 'currency_mismatch';
                    continue;
                }
                $lines[] = ['charge' => $charge->id, 'amount' => $line['amount']];
            }
            $replaces = $replacesId === null ? null : $this->receipts->find($replacesId, true);
            if ($replacesId !== null) {
                $errors += self::replaceable($replaces, $renter, $this->receipts);
            }
            if ($errors !== []) {
                ksort($errors);
                throw ValidationFailed::fields($errors);
            }
            /** @var Party $renter */
            [$payment] = $this->posting->post(
                $renter,
                $amount,
                $receivedOn,
                PaymentMethod::from($method),
                $reference,
                $split === null ? null : $lines,
                $replaces
            );
            return $payment->publicId;
        });
    }

    /**
     * A payment may record again only a voided receipt of the same renter that nothing replaced yet (DOMAIN §11).
     *
     * @return array<string, string>
     */
    private static function replaceable(?Receipt $old, ?Party $renter, ReceiptStore $receipts): array
    {
        $error = match (true) {
            $old === null => 'not_found',
            $old->status() !== ReceiptStatus::Voided => 'not_voided',
            $renter !== null && $old->renterId !== $renter->id => 'other_renter',
            $receipts->replacing($old->id) !== null => 'already_replaced',
            default => null,
        };
        return $error === null ? [] : ['replaces_receipt_id' => $error];
    }
}
