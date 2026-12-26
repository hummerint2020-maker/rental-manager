<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Paper;

/** The logo an account prints on its receipts, statements and reports. */
interface AccountLogos
{
    /** The public id of the logo in use now, or null; a receipt keeps it in its snapshot. */
    public function current(): ?string;

    /** The picture of $id made small enough for paper, or null when it is no longer kept or cannot be read. */
    public function picture(?string $id): ?LogoPicture;
}
