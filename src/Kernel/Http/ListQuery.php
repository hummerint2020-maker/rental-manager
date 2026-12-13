<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use RentalManager\Kernel\Errors\ValidationFailed;

/**
 * ?filter[status]=open&sort=-due_date parsed against per-endpoint whitelists.
 * Controllers pass only whitelisted column names onward; client strings never become SQL identifiers.
 */
final class ListQuery
{
    /** @param array<string, string> $filters */
    private function __construct(
        public readonly array $filters,
        public readonly string $sort,
        public readonly bool $descending,
        public readonly PageRequest $page
    ) {
    }

    /**
     * @param array<string, mixed> $query
     * Filters map a name to its allowed values, or to null for free text up to 100 characters.
     *
     * @param array<string, list<string>|null> $filters
     * @param list<string> $sorts sortable field names
     */
    public static function parse(array $query, array $filters, array $sorts, string $defaultSort): self
    {
        $errors = [];
        $chosen = [];
        $given = $query['filter'] ?? [];
        if (!is_array($given)) {
            $errors['filter'] = 'invalid';
            $given = [];
        }
        foreach ($given as $name => $value) {
            $name = (string) $name;
            if (!array_key_exists($name, $filters)) {
                $errors['filter.' . $name] = 'not_allowed';
                continue;
            }
            $allowed = $filters[$name];
            if (
                !is_string($value) || $value === '' || mb_strlen($value, 'UTF-8') > 100
                || ($allowed !== null && !in_array($value, $allowed, true))
            ) {
                $errors['filter.' . $name] = 'not_allowed';
                continue;
            }
            $chosen[$name] = $value;
        }
        $sort = $query['sort'] ?? $defaultSort;
        $descending = false;
        if (is_string($sort) && str_starts_with($sort, '-')) {
            $descending = true;
            $sort = substr($sort, 1);
        }
        if (!is_string($sort) || !in_array($sort, $sorts, true)) {
            $errors['sort'] = 'not_allowed';
            $sort = ltrim($defaultSort, '-');
            $descending = str_starts_with($defaultSort, '-');
        }
        try {
            $page = PageRequest::fromQuery($query);
        } catch (ValidationFailed $error) {
            /** @var array<string, string> $fields */
            $fields = $error->details()['fields'];
            $errors += $fields;
            $page = null;
        }
        if ($errors !== [] || $page === null) {
            ksort($errors);
            throw ValidationFailed::fields($errors);
        }
        return new self($chosen, $sort, $descending, $page);
    }
}
