<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Presentation;

use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\PageRequest;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Leasing\Application\ContractLifecycle;
use RentalManager\Modules\Leasing\Application\ContractReads;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * Contracts list, detail, drafts, schedule preview, opening balance and lifecycle actions (PLAN T4.6). Money comes
 * and goes as {"amount", "currency"} in the account currency; late fee and increase values are plain integers
 * (minor units for a fixed value, basis points for a percent), as their type says.
 */
final class ContractsController extends BaseController
{
    private const STATUSES = ['draft', 'active', 'terminated', 'ended', 'discarded'];
    private const TERMS = [
        'unit_id', 'renter_id', 'start_date', 'end_date', 'tracking_start_date', 'rent', 'frequency', 'due_day',
        'grace_days', 'late_fee_type', 'late_fee_value', 'increase_type', 'increase_value', 'deposit', 'terms',
    ];
    /** API field => the lifecycle's field, for the money fields that arrive as objects. */
    private const AMOUNTS = ['rent' => 'rent_amount', 'deposit' => 'deposit_amount'];

    public function __construct(
        private readonly ContractLifecycle $lifecycle,
        private readonly ContractReads $reads,
        private readonly AccountRules $rules
    ) {
    }

    public function index(Request $request): Response
    {
        $query = $request->query();
        $page = PageRequest::fromQuery($query);
        $input = $this->input($query)->only('status', 'unit_id', 'renter_id', 'page', 'per_page');
        $status = $input->enum('status', self::STATUSES, false);
        $unit = $input->string('unit_id', false, 26);
        $renter = $input->string('renter_id', false, 26);
        $input->validate();
        [$items, $total] = $this->reads->list(
            $status === null ? [] : [$status],
            $unit,
            $renter,
            $page->offset(),
            $page->perPage
        );
        return $this->page($items, $page, $total);
    }

    public function show(Request $request): Response
    {
        return $this->ok($this->reads->detail($this->publicId($request)));
    }

    public function store(Request $request): Response
    {
        $terms = $this->terms($request->body(), self::TERMS);
        $contract = $this->mapped(fn () => $this->lifecycle->create($terms));
        return $this->created($this->reads->detail($contract->publicId));
    }

    public function update(Request $request): Response
    {
        $id = $this->publicId($request);
        $terms = $this->terms($request->body(), self::TERMS);
        $this->mapped(fn () => $this->lifecycle->update($id, $terms));
        return $this->ok($this->reads->detail($id));
    }

    /** The charges a set of terms would create; nothing is stored. */
    public function preview(Request $request): Response
    {
        $terms = $this->terms($request->body(), self::TERMS);
        return $this->ok(ContractReads::lines($this->mapped(fn () => $this->lifecycle->previewTerms($terms))));
    }

    /** The charges a stored draft would create on activation. */
    public function schedule(Request $request): Response
    {
        $id = $this->publicId($request);
        $this->reads->load($id);
        return $this->ok(ContractReads::lines($this->lifecycle->preview($id)));
    }

    public function openingBalance(Request $request): Response
    {
        $id = $this->publicId($request);
        $body = $request->body();
        $input = $this->input($body)->only('arrears', 'deposit_held', 'credit');
        $input->validate();
        $values = [];
        $errors = [];
        $arrears = $body['arrears'] ?? [];
        if (is_array($arrears) && array_is_list($arrears)) {
            foreach ($arrears as $index => $line) {
                if (is_array($line) && array_key_exists('amount', $line)) {
                    $field = 'opening_balance.arrears.' . $index . '.amount';
                    $line['amount'] = $this->amount($line['amount'], $field, $errors);
                }
                $values['arrears'][] = $line;
            }
        } else {
            $values['arrears'] = $arrears;
        }
        foreach (['deposit_held', 'credit'] as $field) {
            $values[$field] = $this->amount($body[$field] ?? null, 'opening_balance.' . $field, $errors);
        }
        if ($errors !== []) {
            throw ValidationFailed::fields($errors);
        }
        $opening = $this->lifecycle->setOpeningBalance($id, $values);
        return $this->ok(ContractReads::opening($opening));
    }

    public function activate(Request $request): Response
    {
        $id = $this->publicId($request);
        $this->input($request->body())->only()->validate();
        $this->lifecycle->activate($id);
        return $this->ok($this->reads->detail($id));
    }

    public function terminate(Request $request): Response
    {
        $id = $this->publicId($request);
        $input = $this->input($request->body())->only('termination_date');
        $day = $input->string('termination_date', true, 10);
        $input->validate();
        $this->lifecycle->terminate($id, (string) $day);
        return $this->ok($this->reads->detail($id));
    }

    public function amend(Request $request): Response
    {
        $id = $this->publicId($request);
        $values = $this->terms($request->body(), ['effective_date', 'rent']);
        $this->mapped(fn () => $this->lifecycle->amend($id, $values));
        return $this->created($this->reads->detail($id));
    }

    public function renew(Request $request): Response
    {
        $id = $this->publicId($request);
        $body = $request->body();
        $fields = array_values(array_diff(self::TERMS, ['unit_id', 'renter_id']));
        $input = $this->input(['keep_deposit' => $body['keep_deposit'] ?? null]);
        $keep = $input->bool('keep_deposit', false) ?? false;
        $input->validate();
        unset($body['keep_deposit']);
        if ($keep) {
            $fields = array_values(array_diff($fields, ['deposit']));
        }
        $terms = $this->terms($body, $fields);
        $contract = $this->mapped(fn () => $this->lifecycle->renew($id, $terms, $keep));
        return $this->created($this->reads->detail($contract->publicId));
    }

    public function close(Request $request): Response
    {
        $id = $this->publicId($request);
        $this->input($request->body())->only()->validate();
        $this->lifecycle->close($id);
        return $this->ok($this->reads->detail($id));
    }

    public function discard(Request $request): Response
    {
        $id = $this->publicId($request);
        $this->input($request->body())->only()->validate();
        $this->lifecycle->discard($id);
        return $this->ok($this->reads->detail($id));
    }

    /**
     * Checks the field names and turns money objects into the lifecycle's minor-unit fields.
     *
     * @param array<string, mixed> $body
     * @param list<string> $allowed
     * @return array<string, mixed>
     */
    private function terms(array $body, array $allowed): array
    {
        $this->input($body)->only(...$allowed)->validate();
        $errors = [];
        foreach (self::AMOUNTS as $field => $target) {
            if (array_key_exists($field, $body)) {
                $body[$target] = $this->amount($body[$field], $field, $errors);
                unset($body[$field]);
            }
        }
        if ($errors !== []) {
            ksort($errors);
            throw ValidationFailed::fields($errors);
        }
        return $body;
    }

    /**
     * One money field: null stays null, {"amount": int, "currency": <account currency>} becomes the amount.
     *
     * @param array<string, string> $errors
     */
    private function amount(mixed $value, string $field, array &$errors): ?int
    {
        if ($value === null) {
            return null;
        }
        if (
            !is_array($value) || array_keys($value) !== ['amount', 'currency'] || !is_int($value['amount'])
            || !is_string($value['currency'])
        ) {
            $errors[$field] = 'invalid';
            return null;
        }
        if ($value['currency'] !== $this->rules->current()->currency) {
            $errors[$field] = 'currency_mismatch';
            return null;
        }
        return $value['amount'];
    }

    /**
     * Runs a lifecycle call and names its field errors as the API does (rent, deposit).
     *
     * @template T
     * @param callable(): T $call
     * @return T
     */
    private function mapped(callable $call): mixed
    {
        try {
            return $call();
        } catch (ValidationFailed $failed) {
            /** @var array{fields?: array<string, string>} $details */
            $details = $failed->details();
            $fields = [];
            foreach ($details['fields'] ?? [] as $field => $reason) {
                $fields[array_search($field, self::AMOUNTS, true) ?: $field] = $reason;
            }
            ksort($fields);
            throw ValidationFailed::fields($fields);
        }
    }
}
