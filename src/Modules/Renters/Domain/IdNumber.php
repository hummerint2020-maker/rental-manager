<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Domain;

/**
 * A national id or, for a company, its registration number. Spaces and dashes are dropped and letters upper-cased;
 * what remains is 4 to 32 letters or digits. Only the last four characters are ever stored in the clear.
 */
final class IdNumber
{
    public const MIN = 4;
    public const MAX = 32;

    private function __construct(public readonly string $value)
    {
    }

    public static function normalize(string $raw): string
    {
        $digits = strtr($raw, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        return strtoupper((string) preg_replace('/[\s\-\/.]+/u', '', $digits));
    }

    public static function parse(string $raw): ?self
    {
        $value = self::normalize($raw);
        return preg_match('/^[A-Z0-9]{' . self::MIN . ',' . self::MAX . '}$/D', $value) === 1 ? new self($value) : null;
    }

    public function last4(): string
    {
        return substr($this->value, -4);
    }
}
