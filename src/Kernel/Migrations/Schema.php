<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Migrations;

use Closure;

/** Table definitions and seed statements are trusted, source-controlled SQL fragments. */
final class Schema
{
    /**
     * @param Closure(string, string): void $createTable
     * @param null|Closure(string, list<int|string>): int $write
     */
    public function __construct(private readonly Closure $createTable, private readonly ?Closure $write = null)
    {
    }

    /**
     * Runs one trusted INSERT or UPDATE that seeds or backfills rows. `{suffix}` names a plugin table (for example
     * `{plans}`); `%s` and `%d` take $params in order. Write it so a second run changes nothing (INSERT IGNORE on a
     * unique key, or NOT EXISTS).
     */
    public function write(string $trustedTemplate, int|string ...$params): int
    {
        if ($this->write === null) {
            throw new MigrationException('This schema cannot write rows.');
        }
        return ($this->write)($trustedTemplate, array_values($params));
    }

    public function createTable(string $suffix, string $trustedDefinition): void
    {
        ($this->createTable)($suffix, $trustedDefinition);
    }
}
