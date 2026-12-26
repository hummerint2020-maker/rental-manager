<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Domain;

/**
 * One email in the account's language: plain paragraphs and, optionally, a button to a page of the app (a path
 * under /app/, such as `payments/<id>`). `$sender` is the account's own name, so a renter sees which landlord wrote,
 * and `$footer` says why the email came. The channel turns it into the mail it sends.
 */
final class EmailMessage
{
    /** @param list<string> $paragraphs */
    public function __construct(
        public readonly string $to,
        public readonly string $locale,
        public readonly string $subject,
        public readonly array $paragraphs,
        public readonly ?string $appPath = null,
        public readonly ?string $buttonLabel = null,
        public readonly string $sender = '',
        public readonly string $footer = ''
    ) {
    }
}
