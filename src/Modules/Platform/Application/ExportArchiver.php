<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

/** Builds the account's export ZIP and keeps it in private storage. */
interface ExportArchiver
{
    /**
     * Writes one CSV per exported table, a README and, when asked, the documents' files into a ZIP stored for the
     * context's account. Throws when the ZIP cannot be built, so the background job is tried again.
     *
     * @return array{key: string, size: int}
     */
    public function build(bool $includeDocuments, \DateTimeImmutable $now): array;
}
