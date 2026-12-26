<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Paper\AccountLogos;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Settings\Api\AccountRules;
use RentalManager\Modules\Settings\Api\DocumentIssuer;

/**
 * GET /renters/{id}/statement and its CSV and PDF (PLAN T5.8). Without `to` the statement runs to today in the
 * account's time zone; without `from` it starts with the renter's first charge, from a zero balance. A renter sees
 * only their own statement; anyone else's answers 404, as another account's data does. Payments the renter
 * submitted that staff have not decided yet (pending, or waiting on the renter's clarification) come in
 * `pending`, apart from the balance, because they are not money yet (PLAN T6.1).
 */
final class RenterStatements
{
    public function __construct(
        private readonly StatementStore $store,
        private readonly Parties $parties,
        private readonly AccountContext $context,
        private readonly AccountRules $rules,
        private readonly Clock $clock,
        private readonly DocumentIssuer $issuer,
        private readonly ReceiptPdfRenderer $renderer,
        private readonly SubmissionReads $submissions,
        private readonly AccountLogos $logos
    ) {
    }

    /** @return array<string, mixed> */
    public function statement(string $renterId, ?LocalDate $from, ?LocalDate $to): array
    {
        $renter = $this->parties->find($renterId);
        $scoped = $this->context->role === 'renter' ? ($this->context->renterId ?? 0) : null;
        if ($renter === null || ($scoped !== null && $scoped !== $renter->id)) {
            throw new NotFound('not_found', 'Renter not found.');
        }
        $rules = $this->rules->current();
        $zone = new DateTimeZone($rules->timezone);
        $to ??= $this->clock->today($zone);
        if ($from !== null && $from->compare($to) > 0) {
            throw ValidationFailed::fields(['to' => 'too_small']);
        }
        $currency = $rules->currency;
        $result = Statement::build(
            $this->store->charges($renter->id, $currency),
            $this->store->allocations($renter->id, $currency),
            $from,
            $to,
            $zone
        );
        $money = static fn (int $amount): array => ['amount' => $amount, 'currency' => $currency];
        return [
            'renter' => ['id' => $renter->publicId, 'name' => $renter->name],
            'currency' => $currency,
            'from' => $from?->value,
            'to' => $to->value,
            'opening_balance' => $money($result['opening']),
            'total_debit' => $money($result['debit']),
            'total_credit' => $money($result['credit']),
            'closing_balance' => $money($result['closing']),
            'lines' => array_map(static function (array $line) use ($money): array {
                /** @var int $debit */
                $debit = $line['debit'];
                /** @var int $credit */
                $credit = $line['credit'];
                /** @var int $balance */
                $balance = $line['balance'];
                /** @var list<array<string, mixed>> $charges */
                $charges = $line['charges'];
                return [
                    'date' => $line['date'],
                    'kind' => $line['kind'],
                    'debit' => $debit > 0 ? $money($debit) : null,
                    'credit' => $credit > 0 ? $money($credit) : null,
                    'balance' => $money($balance),
                    'charge' => $line['charge'],
                    'transaction' => $line['transaction'],
                    'charges' => array_map(static function (array $charge) use ($money): array {
                        /** @var int $amount */
                        $amount = $charge['amount'];
                        return ['amount' => $money($amount)] + $charge;
                    }, $charges),
                    'reason' => $line['reason'],
                ];
            }, $result['lines']),
            'pending' => $this->submissions->unverified($renter->id, $currency),
        ];
    }

    /** @return array{string, string} the CSV text and its file name */
    public function csv(string $renterId, ?LocalDate $from, ?LocalDate $to): array
    {
        $statement = $this->statement($renterId, $from, $to);
        return [StatementDocument::csv($statement, $this->issuer->locale()), self::filename($statement, 'csv')];
    }

    /** @return array{string, string} the PDF bytes and their file name; rendered fresh, as the ledger moves on */
    public function pdf(string $renterId, ?LocalDate $from, ?LocalDate $to): array
    {
        $statement = $this->statement($renterId, $from, $to);
        $locale = $this->issuer->locale();
        $logo = $this->logos->picture($this->logos->current());
        $html = StatementDocument::html(
            $statement,
            $this->issuer->displayName() ?? '',
            $locale,
            $logo?->forPaper()
        );
        return [$this->renderer->render($html, $locale === 'ar'), self::filename($statement, 'pdf')];
    }

    /** @param array<string, mixed> $statement */
    private static function filename(array $statement, string $extension): string
    {
        /** @var array{name: string} $renter */
        $renter = $statement['renter'];
        $to = is_string($statement['to']) ? $statement['to'] : '';
        return 'statement ' . $renter['name'] . ' ' . $to . '.' . $extension;
    }
}
