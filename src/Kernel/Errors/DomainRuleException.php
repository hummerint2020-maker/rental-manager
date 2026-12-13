<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Errors;

/** A business rule rejected the request (HTTP 422). */
final class DomainRuleException extends ApplicationError
{
}
