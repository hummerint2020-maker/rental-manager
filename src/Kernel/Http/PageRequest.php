<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use RentalManager\Kernel\Errors\ValidationFailed;

/** ?page=1&per_page=25 (max 100). */
final class PageRequest
{
    public const DEFAULT_PER_PAGE = 25;
    public const MAX_PER_PAGE = 100;

    private function __construct(public readonly int $page, public readonly int $perPage)
    {
    }

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query, int $default = self::DEFAULT_PER_PAGE): self
    {
        $errors = [];
        $page = self::positive($query['page'] ?? null, 1, PHP_INT_MAX, 'page', $errors);
        $perPage = self::positive($query['per_page'] ?? null, $default, self::MAX_PER_PAGE, 'per_page', $errors);
        if ($errors !== []) {
            throw ValidationFailed::fields($errors);
        }
        // Keep the SQL offset inside the signed 64-bit range.
        if ($page > intdiv(PHP_INT_MAX, $perPage)) {
            throw ValidationFailed::fields(['page' => 'too_large']);
        }
        return new self($page, $perPage);
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /** @return array{page: int, per_page: int, total: int} */
    public function meta(int $total): array
    {
        return ['page' => $this->page, 'per_page' => $this->perPage, 'total' => $total];
    }

    /** @param array<string, string> $errors */
    private static function positive(mixed $value, int $default, int $max, string $field, array &$errors): int
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (!is_string($value) && !is_int($value) || preg_match('/^[1-9][0-9]{0,17}$/D', (string) $value) !== 1) {
            $errors[$field] = 'invalid';
            return $default;
        }
        if ((int) $value > $max) {
            $errors[$field] = 'too_large';
            return $default;
        }
        return (int) $value;
    }
}
