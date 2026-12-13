<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Errors;

/** The actor lacks permission inside its own account (HTTP 403). */
final class PermissionDenied extends ApplicationError
{
}
