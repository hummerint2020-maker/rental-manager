<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\PageRequest;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Billing\Application\BillingReads;

/** Charges of the account, oldest due date first; a renter sees only their own (PLAN T5.2). */
final class ChargesController extends BaseController
{
    private const STATUSES = ['open', 'settled', 'waived', 'cancelled'];

    public function __construct(private readonly BillingReads $reads)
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
}
