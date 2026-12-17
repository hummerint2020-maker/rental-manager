<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Application;

/**
 * One report laid out for a file: a title, lines that say what it covers, column headings and rows. A cell is text,
 * or an int amount in minor units of `$currency`; the last `$footer` rows are totals.
 */
final class ReportTable
{
    /**
     * @param list<string> $facts
     * @param list<array{label: string, end: bool}> $columns
     * @param list<list<string|int|null>> $rows
     * @param list<list<string|int|null>> $footer
     */
    public function __construct(
        public readonly string $title,
        public readonly string $filename,
        public readonly string $currency,
        public readonly array $facts,
        public readonly array $columns,
        public readonly array $rows,
        public readonly array $footer = [],
        public readonly ?string $empty = null
    ) {
    }
}
