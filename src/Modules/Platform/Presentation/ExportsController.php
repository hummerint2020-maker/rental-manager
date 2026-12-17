<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\FileResponse;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Platform\Application\DataExports;

/** The owner's data export card in Settings (PLAN T9.5): ask for an export, list recent ones, download the ZIP. */
final class ExportsController extends BaseController
{
    public function __construct(private readonly DataExports $exports)
    {
    }

    public function index(Request $request): Response
    {
        return $this->ok($this->exports->recent());
    }

    public function store(Request $request): Response
    {
        $input = $this->input($request->body())->only('include_documents');
        $documents = $input->bool('include_documents', false);
        $input->validate();
        return new Response(202, $this->exports->request($documents === true));
    }

    public function download(Request $request): FileResponse
    {
        $file = $this->exports->download($this->publicId($request));
        return new FileResponse($file['stream'], $file['size'], $file['mime'], $file['filename']);
    }
}
