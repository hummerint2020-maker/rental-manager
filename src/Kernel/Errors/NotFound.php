<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Errors;

/** The resource does not exist or belongs to another account (HTTP 404, never 403). */
final class NotFound extends ApplicationError
{
}
