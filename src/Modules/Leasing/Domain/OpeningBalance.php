<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Domain;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/**
 * What a contract that started before it was registered brings with it (DOMAIN §6, existing contract onboarding):
 * arrears the renter already owes, the part of the deposit already held, and the renter's credit. A draft keeps it
 * until activation records it in Billing.
 */
final class OpeningBalance
{
    public const MAX_ARREARS = 50;
    public const DESCRIPTION_MAX = 190;

    /** @param list<OpeningLine> $arrears */
    public function __construct(
        public readonly array $arrears,
        public readonly ?Money $depositHeld,
        public readonly ?Money $credit
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->arrears === [] && $this->depositHeld === null && $this->credit === null;
    }

    /**
     * Checks the opening balance against the contract it belongs to.
     *
     * @return array<string, string> field => reason, fields under opening_balance
     */
    public function errors(ContractTerms $terms): array
    {
        $errors = [];
        if (count($this->arrears) > self::MAX_ARREARS) {
            $errors['opening_balance.arrears'] = 'too_many';
        }
        foreach ($this->arrears as $index => $line) {
            $field = 'opening_balance.arrears.' . $index . '.';
            $description = trim($line->description);
            if ($description === '') {
                $errors[$field . 'description'] = 'required';
            } elseif (mb_strlen($description) > self::DESCRIPTION_MAX) {
                $errors[$field . 'description'] = 'too_long';
            }
            if ($line->amount->amount <= 0) {
                $errors[$field . 'amount'] = 'not_positive';
            }
        }
        if ($this->depositHeld !== null) {
            if ($this->depositHeld->amount <= 0) {
                $errors['opening_balance.deposit_held'] = 'not_positive';
            } elseif ($terms->depositCarriedOver || $terms->deposit->amount <= 0) {
                $errors['opening_balance.deposit_held'] = 'no_deposit';
            } elseif ($this->depositHeld->compare($terms->deposit) > 0) {
                $errors['opening_balance.deposit_held'] = 'exceeds_deposit';
            }
        }
        if ($this->credit !== null && $this->credit->amount <= 0) {
            $errors['opening_balance.credit'] = 'not_positive';
        }
        return $errors;
    }

    /** @return array{arrears: list<array{description: string, due_date: string, amount: int}>, deposit_held: ?int, credit: ?int} */
    public function toArray(): array
    {
        return [
            'arrears' => array_map(static fn (OpeningLine $line): array => [
                'description' => $line->description,
                'due_date' => $line->dueDate->value,
                'amount' => $line->amount->amount,
            ], $this->arrears),
            'deposit_held' => $this->depositHeld?->amount,
            'credit' => $this->credit?->amount,
        ];
    }

    /** @param array<string, mixed> $stored what toArray() wrote */
    public static function fromArray(array $stored, string $currency): self
    {
        $arrears = [];
        foreach (is_array($stored['arrears'] ?? null) ? $stored['arrears'] : [] as $line) {
            if (is_array($line)) {
                $arrears[] = new OpeningLine(
                    (string) ($line['description'] ?? ''),
                    new LocalDate((string) ($line['due_date'] ?? '')),
                    new Money((int) ($line['amount'] ?? 0), $currency)
                );
            }
        }
        $money = static fn (mixed $value): ?Money => $value === null ? null : new Money((int) $value, $currency);
        return new self($arrears, $money($stored['deposit_held'] ?? null), $money($stored['credit'] ?? null));
    }
}
