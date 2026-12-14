<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Application;

final class GetDocument
{
    public function __construct(private readonly DocumentAccess $access)
    {
    }

    /** @return array<string, mixed> */
    public function __invoke(string $publicId): array
    {
        return DocumentView::of($this->access->load($publicId));
    }
}
