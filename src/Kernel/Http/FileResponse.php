<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use InvalidArgumentException;

/**
 * A file sent as a download. The Router streams it in place of the JSON envelope, always as an attachment with
 * `nosniff` and `no-store`, so a browser never renders or caches it.
 */
final class FileResponse
{
    /** @var resource */
    public readonly mixed $stream;

    /** @param resource $stream */
    public function __construct(
        mixed $stream,
        public readonly int $size,
        public readonly string $mime,
        public readonly string $filename
    ) {
        if (!is_resource($stream)) {
            throw new InvalidArgumentException('A file response needs an open stream.');
        }
        $this->stream = $stream;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        // Older clients read only filename=; it gets the ASCII letters of the name, or "file", and the extension.
        $dot = strrpos($this->filename, '.');
        $stem = $dot === false ? $this->filename : substr($this->filename, 0, $dot);
        $extension = $dot === false ? '' : substr($this->filename, $dot + 1);
        $extension = (string) preg_replace('/[^A-Za-z0-9]+/', '', $extension);
        $stem = trim((string) preg_replace('/[^A-Za-z0-9-]+/', '_', $stem), '_-');
        $ascii = ($stem === '' ? 'file' : $stem) . ($extension === '' ? '' : '.' . $extension);
        return [
            'Content-Type' => $this->mime,
            'Content-Length' => (string) $this->size,
            'Content-Disposition' => sprintf(
                'attachment; filename="%s"; filename*=UTF-8\'\'%s',
                $ascii,
                rawurlencode($this->filename)
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ];
    }
}
