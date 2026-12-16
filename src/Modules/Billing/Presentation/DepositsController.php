<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Presentation;

use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Input;
use RentalManager\Kernel\Http\PageRequest;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Kernel\Money\Money;
use RentalManager\Modules\Billing\Application\DepositReads;
use RentalManager\Modules\Billing\Application\DepositSettlements;

/**
 * Deposits and their settlement (PLAN T7.1, DOMAIN §12): the held deposits list, a contract's deposit, and a
 * settlement staff open, edit as a draft, finalize, and the owner may reverse. Money is {"amount", "currency"} in
 * minor units. A draft's `lines` replace the old ones on every PUT: `damage` and `other` lines carry an `amount`,
 * an `unpaid_charge` line names a `charge_id` of the contract whose amount is what is owed on it.
 */
final class DepositsController extends BaseController
{
    public function __construct(
        private readonly DepositSettlements $settlements,
        private readonly DepositReads $reads
    ) {
    }

    public function index(Request $request): Response
    {
        $query = $request->query();
        $page = PageRequest::fromQuery($query);
        $this->input($query)->only('page', 'per_page')->validate();
        [$items, $total] = $this->reads->held($page->offset(), $page->perPage);
        return $this->page($items, $page, $total);
    }

    public function contract(Request $request): Response
    {
        return $this->ok($this->reads->contract($this->publicId($request)));
    }

    public function open(Request $request): Response
    {
        $this->input($request->body())->only()->validate();
        return $this->created($this->reads->settlement($this->settlements->open($this->publicId($request))));
    }

    public function show(Request $request): Response
    {
        return $this->ok($this->reads->settlement($this->publicId($request)));
    }

    public function update(Request $request): Response
    {
        $body = $request->body();
        $input = $this->input($body)->only('settled_on', 'refund_method', 'refund_reference', 'note', 'lines');
        $settledOn = $input->date('settled_on', false);
        $method = $input->enum('refund_method', DepositSettlements::methods(), false);
        $reference = $input->string('refund_reference', false, DepositSettlements::REFERENCE_MAX);
        $note = $input->string('note', false, DepositSettlements::NOTE_MAX);
        [$lines, $errors] = self::lines($body['lines'] ?? []);
        try {
            $input->validate();
        } catch (ValidationFailed $failed) {
            /** @var array{fields?: array<string, string>} $details */
            $details = $failed->details();
            $errors += $details['fields'] ?? [];
        }
        if ($errors !== []) {
            ksort($errors);
            throw ValidationFailed::fields($errors);
        }
        $id = $this->settlements->edit($this->publicId($request), $settledOn, $method, $reference, $note, $lines);
        return $this->ok($this->reads->settlement($id));
    }

    public function finalize(Request $request): Response
    {
        $this->input($request->body())->only()->validate();
        return $this->ok($this->reads->settlement($this->settlements->finalize($this->publicId($request))));
    }

    public function reverse(Request $request): Response
    {
        $body = $request->body();
        $input = $this->input($body)->only('reason', 'password');
        $reason = $input->string('reason', true, DepositSettlements::REASON_MAX);
        // Passwords are taken as typed: never trimmed.
        $password = $body['password'] ?? null;
        $errors = [];
        if (!is_string($password) || $password === '') {
            $errors['password'] = 'required';
        } elseif (strlen($password) > 4096) {
            $errors['password'] = 'too_long';
        }
        try {
            $input->validate();
        } catch (ValidationFailed $failed) {
            /** @var array{fields?: array<string, string>} $details */
            $details = $failed->details();
            $errors += $details['fields'] ?? [];
        }
        if ($errors !== [] || $reason === null || !is_string($password)) {
            ksort($errors);
            throw ValidationFailed::fields($errors);
        }
        $id = $this->settlements->reverse($this->publicId($request), $reason, $password);
        return $this->ok($this->reads->settlement($id));
    }

    /**
     * The draft's lines and their field errors.
     *
     * @return array{
     *     0: list<array{type: string, description: ?string, amount: ?Money, charge_id: ?string}>,
     *     1: array<string, string>
     * }
     */
    private static function lines(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return [[], ['lines' => 'invalid']];
        }
        if (count($value) > DepositSettlements::LINES_MAX) {
            return [[], ['lines' => 'too_large']];
        }
        $errors = [];
        $lines = [];
        foreach ($value as $index => $line) {
            $field = 'lines.' . $index;
            if (!is_array($line) || ($line !== [] && array_is_list($line))) {
                $errors[$field] = 'invalid';
                continue;
            }
            /** @var array<string, mixed> $line */
            $input = (new Input($line))->only('type', 'description', 'amount', 'charge_id');
            $type = $input->enum('type', DepositSettlements::lineTypes());
            $description = $input->string('description', false, DepositSettlements::DESCRIPTION_MAX);
            $byCharge = $type === DepositSettlements::UNPAID_CHARGE;
            $amount = $byCharge ? null : $input->money('amount', $type !== null);
            $charge = $byCharge ? $input->string('charge_id', true, 26) : null;
            if ($byCharge && array_key_exists('amount', $line) && $line['amount'] !== null) {
                $errors[$field . '.amount'] = 'not_allowed';
            }
            if (!$byCharge && array_key_exists('charge_id', $line) && $line['charge_id'] !== null) {
                $errors[$field . '.charge_id'] = 'not_allowed';
            }
            try {
                $input->validate();
            } catch (ValidationFailed $failed) {
                /** @var array{fields?: array<string, string>} $details */
                $details = $failed->details();
                foreach ($details['fields'] ?? [] as $name => $code) {
                    $errors[$field . '.' . $name] = $code;
                }
                continue;
            }
            if ($type === null) {
                continue;
            }
            $lines[] = ['type' => $type, 'description' => $description, 'amount' => $amount, 'charge_id' => $charge];
        }
        return [$lines, $errors];
    }
}
