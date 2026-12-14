<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

/**
 * One file from a multipart request. The client's name and type are only hints for display; what the file is
 * gets decided from its contents. The Router passes on only files PHP itself received as uploads.
 */
final class UploadedFile
{
    public function __construct(
        public readonly string $path,
        public readonly string $clientName,
        public readonly int $size,
        public readonly int $error
    ) {
    }

    public function ok(): bool
    {
        return $this->error === UPLOAD_ERR_OK && $this->path !== '' && is_file($this->path);
    }

    /** True when PHP stopped the upload for its own size limits (upload_max_filesize, post_max_size or the form). */
    public function tooLarge(): bool
    {
        return in_array($this->error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
    }
}
