<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Presentation;

use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Input;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Application\BillingReads;
use RentalManager\Modules\Billing\Application\RecordPayment;
use RentalManager\Modules\Billing\Application\RefundCredit;
use RentalManager\Modules\Billing\Application\ReversePayment;
use RentalManager\Modules\Billing\Application\UseCredit;

/**
 * Manual payments and renter credit (PLAN T5.2). Money is {"amount", "currency"} in minor units. Without
 * `allocations` the payment goes to the renter's oldest open charges first; with it, exactly as split. Whatever
 * is not split stays as the renter's credit. `replaces_receipt_id` names the voided receipt this payment records
 * again (DOMAIN §11). The owner reverses a payment with a reason and their password (PLAN T5.5). Staff put credit
 * towards a charge or record paying it back (PLAN T5.6).
 */
final class PaymentsController extends BaseController
{
    public function __construct(
        private readonly RecordPayment $payments,
        private readonly ReversePayment $reverse,
        private readonly UseCredit $useCredit,
        private readonly RefundCredit $refundCredit,
        private readonly BillingReads $reads
    ) {
    }

    public function store(Request $request): Response
    {
        $body = $request->body();
        $input = $this->input($body)->only(
            'renter_id',
            'amount',
            'received_on',
            'method',
            'reference',
            'allocations',
            'replaces_receipt_id'
        );
        $renter = $input->string('renter_id', true, 26);
        $amount = $input->money('amount');
        $received = $input->date('received_on');
        $method = $input->enum('method', RecordPayment::methods());
        $reference = $input->string('reference', false, 190);
        $replaces = $input->string('replaces_receipt_id', false, 26);
        [$split, $errors] = $this->split($body['allocations'] ?? null, array_key_exists('allocations', $body));
        try {
            $input->validate();
        } catch (ValidationFailed $failed) {
            /** @var array{fields?: array<string, string>} $details */
            $details = $failed->details();
            $errors += $details['fields'] ?? [];
        }
        if ($errors !== [] || $renter === null || $amount === null || $received === null || $method === null) {
            ksort($errors);
            throw ValidationFailed::fields($errors);
        }
        $id = $this->payments->record($renter, $amount, $received, $method, $reference, $split, $replaces);
        return $this->created($this->reads->payment($id));
    }

    public function show(Request $request): Response
    {
        return $this->ok($this->reads->payment($this->publicId($request)));
    }

    public function reverse(Request $request): Response
    {
        $body = $request->body();
        $input = $this->input($body)->only('reason', 'password');
        $reason = $input->string('reason', true, ReversePayment::REASON_MAX);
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
        $id = ($this->reverse)($this->publicId($request), $reason, $password);
        return $this->ok($this->reads->payment($id));
    }

    public function credit(Request $request): Response
    {
        return $this->ok($this->reads->credit($this->publicId($request)));
    }

    public function allocateCredit(Request $request): Response
    {
        $input = $this->input($request->body())->only('charge_id', 'amount');
        $charge = $input->string('charge_id', true, 26);
        $amount = $input->money('amount');
        $input->validate();
        /** @var string $charge */
        /** @var Money $amount */
        $renter = $this->publicId($request);
        $chargeId = ($this->useCredit)($renter, $charge, $amount);
        return $this->ok($this->reads->credit($renter) + ['charge' => $this->reads->charge($chargeId)]);
    }

    public function refundCredit(Request $request): Response
    {
        $input = $this->input($request->body())->only('amount', 'paid_on', 'method', 'reference');
        $amount = $input->money('amount');
        $paidOn = $input->date('paid_on');
        $method = $input->enum('method', RefundCredit::methods());
        $reference = $input->string('reference', false, 190);
        $input->validate();
        /** @var Money $amount */
        /** @var LocalDate $paidOn */
        /** @var string $method */
        $renter = $this->publicId($request);
        $id = ($this->refundCredit)($renter, $amount, $paidOn, $method, $reference);
        return $this->created($this->reads->credit($renter) + ['refund' => $this->reads->refund($id)]);
    }

    /**
     * The manual split and its field errors; a null split means "oldest charges first".
     *
     * @return array{0: list<array{charge_id: string, amount: Money}>|null, 1: array<string, string>}
     */
    private function split(mixed $value, bool $given): array
    {
        if (!$given || $value === null) {
            return [null, []];
        }
        if (!is_array($value) || !array_is_list($value)) {
            return [null, ['allocations' => 'invalid']];
        }
        if (count($value) > RecordPayment::MAX_LINES) {
            return [null, ['allocations' => 'too_large']];
        }
        $errors = [];
        $lines = [];
        foreach ($value as $index => $line) {
            $field = 'allocations.' . $index;
            if (!is_array($line) || array_is_list($line)) {
                $errors[$field] = 'invalid';
                continue;
            }
            /** @var array<string, mixed> $line */
            $input = new Input($line);
            $input->only('charge_id', 'amount');
            $charge = $input->string('charge_id', true, 26);
            $amount = $input->money('amount');
            try {
                $input->validate();
            } catch (ValidationFailed $failed) {
                /** @var array{fields?: array<string, string>} $details */
                $details = $failed->details();
                foreach ($details['fields'] ?? [] as $name => $reason) {
                    $errors[$field . '.' . $name] = $reason;
                }
                continue;
            }
            if ($charge !== null && $amount !== null) {
                $lines[] = ['charge_id' => $charge, 'amount' => $amount];
            }
        }
        return [$errors === [] ? $lines : null, $errors];
    }
}
