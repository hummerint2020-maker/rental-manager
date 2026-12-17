<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Presentation;

use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\FileResponse;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Kernel\Http\PageRequest;
use RentalManager\Modules\Documents\Application\DocumentAccess;
use RentalManager\Modules\Documents\Application\DownloadDocument;
use RentalManager\Modules\Documents\Application\GetDocument;
use RentalManager\Modules\Documents\Application\UploadDocument;

/**
 * Upload (multipart field `file` plus `type`), details and download of documents (PLAN T3.5), and a renter's
 * upload of a payment proof (PLAN T6.1), and the list a caller may see (PLAN T6.4).
 */
final class DocumentsController extends BaseController
{
    public function __construct(
        private readonly UploadDocument $upload,
        private readonly GetDocument $get,
        private readonly DownloadDocument $download,
        private readonly DocumentAccess $access
    ) {
    }

    /** The documents the caller may see (a renter: their own, not internal), newest first (PLAN T6.4). */
    public function index(Request $request): Response
    {
        $query = $request->query();
        $page = PageRequest::fromQuery($query);
        $this->input($query)->only('page', 'per_page')->validate();
        [$items, $total] = $this->access->list($page->offset(), $page->perPage);
        return $this->page($items, $page, $total);
    }

    public function store(Request $request): Response
    {
        $input = $this->input($request->body())->only('type', 'consent');
        $type = $input->enum('type', UploadDocument::types(), true);
        $consent = $request->body()['consent'] ?? false;
        $input->validate();
        // Multipart fields arrive as text, so a ticked box comes as "1" or "true".
        $consent = in_array($consent, [true, 1, '1', 'true'], true);
        return $this->created($this->upload((string) $type, $request, $consent));
    }

    /** A renter's proof of payment (PLAN T6.1): always `payment_proof`, kept pending until a submission claims it. */
    public function storeProof(Request $request): Response
    {
        $this->input($request->body())->only()->validate();
        return $this->created($this->upload('payment_proof', $request));
    }

    /** A photo for a maintenance request or note (PLAN T7.3): an image, kept pending until the request takes it. */
    public function storeMaintenancePhoto(Request $request): Response
    {
        $this->input($request->body())->only()->validate();
        return $this->created($this->upload('maintenance_photo', $request));
    }

    public function show(Request $request): Response
    {
        return $this->ok(($this->get)($this->publicId($request)));
    }

    public function download(Request $request): FileResponse
    {
        $file = ($this->download)($this->publicId($request));
        return new FileResponse($file['stream'], $file['size'], $file['mime'], $file['filename']);
    }

    /** @return array<string, mixed> */
    private function upload(string $type, Request $request, bool $consent = false): array
    {
        $file = $request->file('file');
        if ($file !== null && $file->tooLarge()) {
            throw new DomainRuleException('file_too_large', 'The file is larger than the server accepts.');
        }
        if ($file === null || !$file->ok()) {
            throw new ValidationFailed('validation_failed', 'Send one file in the "file" field.', [
                'fields' => ['file' => 'required'],
            ]);
        }
        return ($this->upload)($type, $file->path, $file->size, $file->clientName, $consent);
    }
}
