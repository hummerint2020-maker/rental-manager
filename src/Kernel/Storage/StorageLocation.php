<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Storage;

/**
 * Where private files live. `url` is set only for the protected uploads fallback, so the health canary can try to
 * fetch a file over HTTP and expect a refusal; a root outside the web root has no URL at all.
 */
final class StorageLocation
{
    public function __construct(
        public readonly string $path,
        public readonly ?string $url,
        public readonly bool $configuredIgnored = false
    ) {
    }

    public function outsideWebRoot(): bool
    {
        return $this->url === null;
    }
}
