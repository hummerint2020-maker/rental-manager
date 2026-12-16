<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\PageRequest;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Expenses\Application\ExpenseInput;
use RentalManager\Modules\Expenses\Application\ExpenseReads;
use RentalManager\Modules\Expenses\Application\Expenses;

/** The expense board, one expense, and recording, editing, archiving and deleting them (PLAN T7.2). */
final class ExpensesController extends BaseController
{
    private const FIELDS = [
        'unit_id', 'spent_on', 'category', 'amount', 'supplier', 'method', 'note', 'responsibility', 'document_id',
    ];

    public function __construct(private readonly ExpenseReads $reads, private readonly Expenses $expenses)
    {
    }

    public function index(Request $request): Response
    {
        $query = $request->query();
        $page = PageRequest::fromQuery($query);
        $input = $this->input($query)->only(
            'unit_id',
            'category',
            'responsibility',
            'from',
            'to',
            'archived',
            'page',
            'per_page'
        );
        $unit = $input->string('unit_id', false, 26);
        $category = $input->enum('category', Expenses::categories(), false);
        $responsibility = $input->enum('responsibility', Expenses::responsibilities(), false);
        $from = $input->date('from', false);
        $to = $input->date('to', false);
        $archived = $input->enum('archived', ['0', '1'], false);
        $input->validate();
        [$items, $total, $sum] = $this->reads->list(
            $unit,
            $category,
            $responsibility,
            $from,
            $to,
            $archived === '1',
            $page->offset(),
            $page->perPage
        );
        return new Response(200, $items, $page->meta($total) + ['sum' => $sum]);
    }

    public function show(Request $request): Response
    {
        return $this->ok($this->reads->show($this->publicId($request)));
    }

    public function store(Request $request): Response
    {
        $id = $this->expenses->create($this->form($request));
        return $this->created($this->reads->show($id));
    }

    public function update(Request $request): Response
    {
        $id = $this->expenses->update($this->publicId($request), $this->form($request));
        return $this->ok($this->reads->show($id));
    }

    public function destroy(Request $request): Response
    {
        $this->expenses->delete($this->publicId($request));
        return $this->noContent();
    }

    public function archive(Request $request): Response
    {
        return $this->ok($this->reads->show($this->expenses->archive($this->publicId($request))));
    }

    public function restore(Request $request): Response
    {
        return $this->ok($this->reads->show($this->expenses->restore($this->publicId($request))));
    }

    private function form(Request $request): ExpenseInput
    {
        $input = $this->input($request->body())->only(...self::FIELDS);
        $unit = $input->string('unit_id', true, 26);
        $spentOn = $input->date('spent_on');
        $category = $input->enum('category', Expenses::categories());
        $amount = $input->money('amount');
        $supplier = $input->string('supplier', false, 190);
        $method = $input->enum('method', Expenses::methods(), false);
        $note = $input->string('note', false, 1000);
        $responsibility = $input->enum('responsibility', Expenses::responsibilities());
        $document = $input->string('document_id', false, 26);
        $input->validate();
        /** @var string $unit */
        /** @var LocalDate $spentOn */
        /** @var string $category */
        /** @var Money $amount */
        /** @var string $responsibility */
        return new ExpenseInput(
            $unit,
            $spentOn,
            $category,
            $amount,
            $supplier,
            $method,
            $note,
            $responsibility,
            $document
        );
    }
}
