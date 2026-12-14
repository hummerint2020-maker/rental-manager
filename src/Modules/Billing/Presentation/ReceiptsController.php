<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\FileResponse;
use RentalManager\Kernel\Http\PageRequest;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Billing\Application\ReceiptPdfs;
use RentalManager\Modules\Billing\Application\ReceiptReads;

/** The receipt register, newest first, one receipt with its snapshot (PLAN T5.3) and its PDF (PLAN T5.4). */
final class ReceiptsController extends BaseController
{
    public function __construct(private readonly ReceiptReads $reads, private readonly ReceiptPdfs $pdfs)
    {
    }

    public function index(Request $request): Response
    {
        $query = $request->query();
        $page = PageRequest::fromQuery($query);
        $input = $this->input($query)->only('renter_id', 'status', 'from', 'to', 'number', 'page', 'per_page');
        $renter = $input->string('renter_id', false, 26);
        $status = $input->enum('status', ReceiptReads::statuses(), false);
        $from = $input->date('from', false);
        $to = $input->date('to', false);
        $number = $input->string('number', false, 40);
        $input->validate();
        [$items, $total] = $this->reads->search(
            $renter,
            $status,
            $from,
            $to,
            $number === null || trim($number) === '' ? null : trim($number),
            $page->offset(),
            $page->perPage
        );
        return $this->page($items, $page, $total);
    }

    public function show(Request $request): Response
    {
        return $this->ok($this->reads->receipt($this->publicId($request)));
    }

    public function pdf(Request $request): FileResponse
    {
        $file = ($this->pdfs)($this->publicId($request));
        return new FileResponse($file->stream, $file->size, $file->mime, $file->filename);
    }
}
