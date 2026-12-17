<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Export;

/**
 * The current account's records for its data export (PLAN T9.5), read-only and always scoped to the account in
 * the context. Reporting implements it, since only Reporting may read across module tables (AGENTS.md rule 6).
 */
interface AccountExportSource
{
    /** @return list<string> the CSV files of the export, by name without extension, in export order */
    public function tables(): array;

    /**
     * One file's rows: the header first, then one row per record, oldest first. An unknown name yields nothing.
     *
     * @return iterable<int, list<string>>
     */
    public function rows(string $table): iterable;

    /**
     * Calls $each once per stored file of the account's attached documents with its path inside the export and an
     * open stream, which the source closes after the call. Files whose bytes are gone are skipped.
     *
     * @param \Closure(string, resource): void $each
     * @return int how many files were handed over
     */
    public function documents(\Closure $each): int;
}
