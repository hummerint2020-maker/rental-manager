<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use LogicException;
use RentalManager\Modules\Identity\Application\SmsGateway;

/** Until an SMS provider is chosen (PLAN T12.4), no text messages go out. */
final class NoSmsGateway implements SmsGateway
{
    public function available(): bool
    {
        return false;
    }

    public function send(string $mobile, string $message): void
    {
        throw new LogicException('No SMS provider is configured.');
    }
}
