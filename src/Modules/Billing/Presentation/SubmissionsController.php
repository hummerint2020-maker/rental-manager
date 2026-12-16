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
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Application\PaymentSubmissions;
use RentalManager\Modules\Billing\Application\RecordPayment;
use RentalManager\Modules\Billing\Application\SubmissionDecisions;
use RentalManager\Modules\Billing\Application\SubmissionReads;

/**
 * A renter's payment submissions (PLAN T6.1): create, change after a clarification request, withdraw, and the
 * list and detail staff and renters read. Money is {"amount", "currency"} in minor units. `charge_ids` names the
 * renter's own open charges the money was meant for; `document_ids` names proof files the renter uploaded with
 * POST /documents/payment-proofs, required unless `method` is cash. Staff approve (optionally confirming another
 * `amount`, `received_on` or `allocations` split), reject with a `reason_code`, or ask for a clarification with a
 * `note` (PLAN T6.2).
 */
final class SubmissionsController extends BaseController
{
    private const FIELDS = ['amount', 'paid_on', 'method', 'reference', 'note', 'charge_ids', 'document_ids'];

    public function __construct(
        private readonly PaymentSubmissions $submissions,
        private readonly SubmissionDecisions $decisions,
        private readonly SubmissionReads $reads
    ) {
    }

    public function index(Request $request): Response
    {
        $query = $request->query();
        $page = PageRequest::fromQuery($query);
        $input = $this->input($query)->only('renter_id', 'status', 'page', 'per_page');
        $renter = $input->string('renter_id', false, 26);
        $status = $input->enum('status', SubmissionReads::statuses(), false);
        $input->validate();
        [$items, $total] = $this->reads->search($renter, $status, $page->offset(), $page->perPage);
        return $this->page($items, $page, $total);
    }

    public function show(Request $request): Response
    {
        return $this->ok($this->reads->submission($this->publicId($request)));
    }

    public function store(Request $request): Response
    {
        $claim = $this->claim($request->body(), false);
        $id = $this->submissions->submit(
            $claim['amount'],
            $claim['paid_on'],
            $claim['method'],
            $claim['reference'],
            $claim['note'],
            $claim['charge_ids'] ?? [],
            $claim['document_ids']
        );
        return $this->created($this->reads->submission($id));
    }

    public function update(Request $request): Response
    {
        $claim = $this->claim($request->body(), true);
        $id = $this->submissions->resubmit(
            $this->publicId($request),
            $claim['amount'],
            $claim['paid_on'],
            $claim['method'],
            $claim['reference'],
            $claim['note'],
            $claim['charge_ids'],
            $claim['document_ids']
        );
        return $this->ok($this->reads->submission($id));
    }

    public function withdraw(Request $request): Response
    {
        $input = $this->input($request->body())->only('note');
        $note = $input->string('note', false, PaymentSubmissions::NOTE_MAX);
        $input->validate();
        return $this->ok($this->reads->submission($this->submissions->withdraw($this->publicId($request), $note)));
    }

    public function approve(Request $request): Response
    {
        $body = $request->body();
        $input = $this->input($body)->only('amount', 'received_on', 'allocations');
        $amount = $input->money('amount', false);
        $received = $input->date('received_on', false);
        [$split, $errors] = self::split($body['allocations'] ?? null, array_key_exists('allocations', $body));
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
        $id = $this->decisions->approve($this->publicId($request), $amount, $received, $split);
        return $this->ok($this->reads->submission($id));
    }

    public function reject(Request $request): Response
    {
        $input = $this->input($request->body())->only('reason_code', 'note');
        $reason = $input->enum('reason_code', SubmissionDecisions::REJECT_REASONS);
        $note = $input->string('note', false, SubmissionDecisions::NOTE_MAX);
        $input->validate();
        /** @var string $reason */
        return $this->ok($this->reads->submission($this->decisions->reject($this->publicId($request), $reason, $note)));
    }

    public function clarify(Request $request): Response
    {
        $input = $this->input($request->body())->only('note');
        $note = $input->string('note', true, SubmissionDecisions::NOTE_MAX);
        $input->validate();
        /** @var string $note */
        return $this->ok($this->reads->submission($this->decisions->clarify($this->publicId($request), $note)));
    }

    /**
     * @param array<string, mixed> $body
     * @return array{
     *     amount: Money, paid_on: LocalDate, method: string, reference: ?string, note: ?string,
     *     charge_ids: list<string>|null, document_ids: list<string>
     * }
     */
    private function claim(array $body, bool $keepCharges): array
    {
        $input = $this->input($body)->only(...self::FIELDS);
        $amount = $input->money('amount');
        $paidOn = $input->date('paid_on');
        $method = $input->enum('method', PaymentSubmissions::methods());
        $reference = $input->string('reference', false, PaymentSubmissions::REFERENCE_MAX);
        $note = $input->string('note', false, PaymentSubmissions::NOTE_MAX);
        $errors = [];
        $charges = self::ids($body, 'charge_ids', PaymentSubmissions::MAX_CHARGES, $errors);
        $documents = self::ids($body, 'document_ids', PaymentSubmissions::MAX_DOCUMENTS, $errors);
        try {
            $input->validate();
        } catch (ValidationFailed $failed) {
            /** @var array{fields?: array<string, string>} $details */
            $details = $failed->details();
            $errors += $details['fields'] ?? [];
        }
        if ($errors !== [] || $amount === null || $paidOn === null || $method === null) {
            ksort($errors);
            throw ValidationFailed::fields($errors);
        }
        return [
            'amount' => $amount,
            'paid_on' => $paidOn,
            'method' => $method,
            'reference' => $reference,
            'note' => $note,
            'charge_ids' => $charges ?? ($keepCharges ? null : []),
            'document_ids' => $documents ?? [],
        ];
    }

    /**
     * A list of public ids, or null when the field is absent.
     *
     * @param array<string, mixed> $body
     * @param array<string, string> $errors
     * @return list<string>|null
     */
    private static function ids(array $body, string $field, int $max, array &$errors): ?array
    {
        if (!array_key_exists($field, $body) || $body[$field] === null) {
            return null;
        }
        $value = $body[$field];
        if (!is_array($value) || !array_is_list($value)) {
            $errors[$field] = 'invalid';
            return null;
        }
        if (count($value) > $max) {
            $errors[$field] = 'too_large';
            return null;
        }
        $ids = [];
        foreach ($value as $index => $id) {
            if (!is_string($id) || preg_match('/^[0-9A-Za-z]{1,26}$/D', $id) !== 1) {
                $errors[$field . '.' . $index] = 'invalid';
                continue;
            }
            $ids[] = $id;
        }
        return $ids;
    }

    /**
     * The approver's split and its field errors; a null split means "oldest charges first".
     *
     * @return array{0: list<array{charge_id: string, amount: Money}>|null, 1: array<string, string>}
     */
    private static function split(mixed $value, bool $given): array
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
            $input = (new Input($line))->only('charge_id', 'amount');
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
