<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use RentalManager\Kernel\Errors\NotFound;

/** Helpers for Presentation controllers. Controllers map HTTP to use cases and hold no business rules. */
abstract class BaseController
{
    /** @param array<string, mixed> $meta */
    protected function ok(mixed $data, array $meta = []): Response
    {
        return new Response(200, $data, $meta);
    }

    protected function created(mixed $data): Response
    {
        return new Response(201, $data);
    }

    protected function noContent(): Response
    {
        return new Response(204);
    }

    /** @param list<mixed> $items */
    protected function page(array $items, PageRequest $page, int $total): Response
    {
        return new Response(200, $items, $page->meta($total));
    }

    /** @param array<string, mixed> $values */
    protected function input(array $values): Input
    {
        return new Input($values);
    }

    /** Public ids are 26-character Crockford ULIDs; anything else cannot exist, so it is a 404. */
    protected function publicId(Request $request, string $param = 'id'): string
    {
        $id = $request->param($param);
        if ($id === null || preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/D', $id) !== 1) {
            throw new NotFound('not_found', 'Unknown resource id.');
        }
        return $id;
    }
}
