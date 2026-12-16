<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\PageRequest;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Application\BillingReads;
use RentalManager\Modules\Billing\Application\ManageCharges;

/**
 * Charges of the account, oldest due date first; a renter sees only their own (PLAN T5.2). Staff add a charge to a
 * contract by hand or waive what is left on one with a reason (PLAN T5.7).
 */
final class ChargesController extends BaseController
{
    private const STATUSES = ['open', 'settled', 'waived', 'cancelled'];
    private const REASON_MAX = 500;
    private const DESCRIPTION_MAX = 190;

    public function __construct(private readonly BillingReads $reads, private readonly ManageCharges $manage)
    {
    }

    public function index(Request $request): Response
    {
        $query = $request->query();
        $page = PageRequest::fromQuery($query);
        $input = $this->input($query)->only('renter_id', 'status', 'page', 'per_page');
        $renter = $input->string('renter_id', false, 26);
        $status = $input->enum('status', self::STATUSES, false);
        $input->validate();
        [$items, $total] = $this->reads->charges(
            $renter,
            $status === null ? [] : [$status],
            $page->offset(),
            $page->perPage
        );
        return $this->page($items, $page, $total);
    }

    public function store(Request $request): Response
    {
        $input = $this->input($request->body())->only('contract_id', 'type', 'amount', 'due_date', 'description');
        $contract = $input->string('contract_id', true, 26);
        $type = $input->enum('type', ManageCharges::types());
        $amount = $input->money('amount');
        $due = $input->date('due_date');
        $description = $input->string('description', false, self::DESCRIPTION_MAX);
        $input->validate();
        /** @var string $contract */
        /** @var string $type */
        /** @var Money $amount */
        /** @var LocalDate $due */
        $id = $this->manage->add($contract, $type, $amount, $due, $description);
        return $this->created($this->reads->charge($id));
    }

    public function waive(Request $request): Response
    {
        $input = $this->input($request->body())->only('reason');
        $reason = $input->string('reason', true, self::REASON_MAX);
        $input->validate();
        /** @var string $reason */
        return $this->ok($this->reads->charge($this->manage->waive($this->publicId($request), $reason)));
    }
}
