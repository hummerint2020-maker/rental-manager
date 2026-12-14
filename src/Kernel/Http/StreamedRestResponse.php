<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use WP_REST_Response;

/** A REST response whose body is a file; `Router::serve()` writes it out instead of JSON. */
final class StreamedRestResponse extends WP_REST_Response
{
    public function __construct(public readonly FileResponse $file)
    {
        parent::__construct(null, 200);
    }
}
