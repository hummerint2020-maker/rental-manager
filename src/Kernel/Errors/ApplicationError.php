<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Errors;

use RuntimeException;
use Throwable;

/**
 * Base for expected failures that the HTTP layer maps to an error envelope.
 * The message is for logs and developers; clients get a localized message chosen by error code.
 */
abstract class ApplicationError extends RuntimeException
{
    /** @param array<string, mixed> $details */
    public function __construct(
        private readonly string $errorCode,
        string $message = '',
        private readonly array $details = [],
        ?Throwable $previous = null
    ) {
        if (preg_match('/^[a-z][a-z0-9_]{1,63}$/D', $errorCode) !== 1) {
            throw new \InvalidArgumentException('Error codes are snake_case identifiers.');
        }
        parent::__construct($message === '' ? $errorCode : $message, 0, $previous);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return $this->details;
    }
}
