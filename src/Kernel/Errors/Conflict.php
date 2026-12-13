<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Errors;

/** The resource state or a concurrent request conflicts with the request (HTTP 409). */
final class Conflict extends ApplicationError
{
}
