<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Errors;

/** Request input is malformed (HTTP 400). Details map field names to stable reason codes. */
final class ValidationFailed extends ApplicationError
{
    /** @param array<string, string> $fields */
    public static function fields(array $fields): self
    {
        return new self('validation_failed', 'Request validation failed.', ['fields' => $fields]);
    }
}
