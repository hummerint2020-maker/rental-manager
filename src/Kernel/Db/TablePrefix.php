<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Db;

use InvalidArgumentException;

/** Builds full rm_* table names from the WordPress prefix, so module wiring never touches $wpdb. */
final class TablePrefix
{
    public function __construct(private readonly string $prefix)
    {
        if (preg_match('/^[A-Za-z0-9_]*$/D', $prefix) !== 1) {
            throw new InvalidArgumentException('Invalid database table prefix.');
        }
    }

    public function table(string $suffix): string
    {
        $table = $this->prefix . 'rm_' . $suffix;
        if (preg_match('/^[a-z][a-z0-9_]*$/D', $suffix) !== 1 || strlen($table) > 64) {
            throw new InvalidArgumentException('Invalid Rental Manager table suffix.');
        }
        return $table;
    }
}
